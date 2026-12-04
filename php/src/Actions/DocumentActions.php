<?php
declare(strict_types=1);

namespace ReGen\Actions;

use ReGen\CoverLetterRepository;
use ReGen\CoverLetterTemplate;
use ReGen\Http;
use ReGen\OpenAIServiceException;
use ReGen\RateLimiter;
use ReGen\RenderSlot;
use ReGen\ResumeTemplate;
use ReGen\Sanitizer;
use ReGen\Session;
use ReGen\TemplateCatalog;

trait DocumentActions
{
    private function coverLetters(string $path, string $method): never
    {
        $this->requireAuth();
        $resume = $this->resumes->getPrimaryByUser(Session::userId());
        $studio = $path === '/api/cover-letters' && $method === 'GET' && ($_GET['view'] ?? null) === 'studio';
        if ($studio && $resume === null) Http::json(['success'=>true, 'data'=>[], 'studio'=>null]);
        if ($resume === null) Http::json(['success'=>false, 'message'=>'Create your resume before creating a cover letter.'], 409);
        if ($path === '/api/cover-letters/document' && $method === 'POST') {
            $this->previewLetterDraft($resume['resume_data']);
        }
        $repo = new CoverLetterRepository($this->db);
        preg_match('#^/api/cover-letters/(\d+)(?:/(ai-suggest|preview|pdf|document))?$#', $path, $matches);
        $id = isset($matches[1]) ? (int) $matches[1] : null;
        $action = $matches[2] ?? '';
        $letter = $id === null ? null : $repo->get($id, Session::userId());
        if ($id !== null && ($letter === null || (int) $letter['resume_id'] !== (int) $resume['id'])) Http::json(['success'=>false, 'message'=>'Cover letter not found.'], 404);
        $template = TemplateCatalog::get($resume['resume_data']['templateId'] ?? 'classic');
        if ($method === 'GET' && $action === '' && $id === null) {
            $letters = $repo->list(Session::userId());
            $settings = array_intersect_key($resume['resume_data'], array_flip(['templateId', 'appearance', 'writing', 'sectionOrder']));
            $payload = ['success'=>true, 'data'=>$letters, 'template'=>$template, 'settings'=>$settings,
                'documentGeneration'=>\ReGen\DocumentWriteGuard::generation($this->db, Session::userId())];
            if ($studio) {
                $candidate = $_GET['letter'] ?? '';
                $selected = $candidate !== '' ? $candidate : ($letters[0]['id'] ?? null);
                $draft = is_scalar($selected) && ctype_digit((string) $selected) ? $repo->get((int) $selected, Session::userId()) : null;
                $payload['studio'] = [
                    'accountId' => Session::userId(),
                    'resumeId' => (int) $resume['id'],
                    'settings' => $settings,
                    'letter' => $draft !== null && (int) $draft['resume_id'] === (int) $resume['id'] ? $draft : null,
                ];
            }
            Http::json($payload);
        }
        if ($method === 'GET' && $action === '' && $id !== null) Http::json(['success'=>true, 'data'=>$letter, 'template'=>$template, 'documentGeneration'=>\ReGen\DocumentWriteGuard::generation($this->db, Session::userId())]);
        if ($method === 'DELETE' && $id !== null && $action === '') {
            $repo->delete($id, Session::userId());
            Http::json(['success'=>true]);
        }
        if ($method === 'GET' && in_array($action, ['preview', 'pdf', 'document'], true)) {
            $html = CoverLetterTemplate::buildHtml($resume['resume_data'], $letter);
            if ($action === 'preview') Http::redirect('/api/cover-letters/'.$id.'/document');
            $this->requireDocumentContacts($resume['resume_data']);
            if (trim((string) ($letter['body'] ?? '')) === '') Http::json(['success'=>false,'message'=>'Write your cover letter before downloading it.'], 422);
            if($action==='pdf')try{(new \ReGen\TemplateAccess($this->db))->assertExport(Session::userId(),$resume['resume_data']['templateId']??'classic');}catch(\ReGen\TemplateAccessDenied $error){$this->templateAccessError($error);}
            RateLimiter::enforce('pdf', (string) Session::userId(), 20, 60);
            $revision = $this->pdfRevision($html, $action === 'pdf');
            if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
            $output = RenderSlot::run(fn(): string => $this->pdf->generateHtml($html,$action==='document'&&$this->previewNeedsWatermark()));
            if($action==='pdf')$this->completeDocumentDownload($resume['resume_data']);else Http::completeSuccess();
            header('Content-Type: application/pdf');
            header('X-Document-Revision: ' . $revision);
            header('Content-Disposition: '.($action==='document'?'inline':'attachment').'; filename="'.\ReGen\ResumeWriting::filename($resume['resume_data'],'letter').'"');
            header('Content-Length: '.strlen($output));
            echo $output;
            exit;
        }
        if (($method === 'POST' && $id === null) || ($method === 'PUT' && $id !== null && $action === '')) {
            RateLimiter::enforce('letter-save', (string) Session::userId(), 60, 60);
            $incoming=Http::jsonBody();
            if($letter!==null)$incoming+=['letter_date'=>$letter['letter_date']??substr($letter['created_at'],0,10),'recipient_address'=>$letter['recipient_address']??''];
            try{$data = CoverLetterRepository::clean($incoming);}catch(\DomainException $error){Http::json(['success'=>false,'message'=>$error->getMessage()],422);}
            if ($data['company'] === '' || $data['role'] === '') Http::json(['success'=>false, 'message'=>'Company name and role are required.'], 422);
            $savedId = $repo->save($id, Session::userId(), (int) $resume['id'], $data);
            Http::json(['success'=>true, 'data'=>$repo->get($savedId, Session::userId())], $id === null ? 201 : 200);
        }
        if ($method === 'POST' && $action === 'ai-suggest') {
            RateLimiter::enforce('letter-ai', (string) Session::userId(), 4, 60);
            $input = Http::jsonBody();
            $draftStyle = $input['draftStyle'] ?? 'standard';
            if (!in_array($draftStyle, ['standard', 'concise'], true)) Http::json(['success'=>false, 'message'=>\ReGen\InterfaceText::text('letter.aiInvalidStyle')], 422);
            try{$data = CoverLetterRepository::clean($input);}catch(\DomainException $error){Http::json(['success'=>false,'message'=>$error->getMessage()],422);}
            if ($data['company'] === '' || $data['role'] === '') Http::json(['success'=>false, 'message'=>'Enter the company and role before using Kerjayaku AI.'], 422);
            $context = $this->ats->safeAiContext($resume['resume_data']);
            $evidence = json_decode($context, true) ?: [];
            unset($evidence['targetRole'], $evidence['jobTitle'], $evidence['careerFocus'], $evidence['targetJobDescription'], $evidence['writing']);
            if (!$this->hasMeaningfulAiValue($evidence)) Http::json(['success'=>false, 'message'=>'Add experience, projects or skills to your resume first so Kerjayaku AI has facts to use.'], 422);
            // ONLY PROFESSIONAL RESUME CONTEXT AND APPLICATION DETAILS REACH THE MODEL.
            unset($data['body'], $data['recipient'], $data['recipient_address'], $data['letter_date']);
            if ($this->containsSensitiveAiText(json_encode($data) ?: '', $resume['resume_data'])) Http::json(['success'=>false, 'message'=>'Remove personal contact details from the company notes or job description before using AI.'], 422);
            if (!$this->openai->enabled()) Http::json(['success'=>false, 'message'=>'Kerjayaku AI is currently unavailable. You can still write and save your letter.'], 503);
            $reservation = $this->reserveAiRequest('cover_letter', $input['expectedCost'] ?? null);
            if (!$reservation['allowed']) Http::json(['success'=>false, 'message'=>($reservation['enabled'] ?? true) === false ? 'Kerjayaku AI is currently paused.' : $this->aiQuotaMessage($reservation), 'quota'=>$this->publicAiQuota($reservation)], ($reservation['enabled'] ?? true) === false ? 503 : 429);
            try {
                if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
                $suggestion = $this->openai->suggestCoverLetter($context, $data, Session::userId(), $draftStyle);
            } catch (\Throwable $error) {
                $this->refundAiRequest($reservation);
                Http::json(['success'=>false, 'message'=>$error instanceof OpenAIServiceException ? $error->getMessage() : 'Kerjayaku AI is temporarily unavailable. Please try again.', 'quota'=>$this->aiQuota->status(Session::userId())], $error instanceof OpenAIServiceException ? $error->httpStatus() : 503);
            }
            $this->finalizeAiRequest($reservation);
            Http::json(['success'=>true, 'suggestion'=>$suggestion, 'quota'=>$this->aiQuota->status(Session::userId())]);
        }
        Http::json(['success'=>false, 'message'=>'Method not allowed.'], 405);
    }

    private function previewLetterDraft(array $resume): never
    {
        RateLimiter::enforce('letter-draft-preview', (string) Session::userId(), 40, 60);
        $input = Http::jsonBody();
        if (!is_array($input['letter'] ?? null)) {
            Http::json(['success'=>false,'message'=>'Invalid letter draft.'], 400);
        }
        try {
            $letter = CoverLetterRepository::clean($input['letter']);
        } catch (\DomainException $error) {
            Http::json(['success'=>false,'message'=>$error->getMessage()], 422);
        }
        if (is_array($input['appearance'] ?? null)) {
            $resume['appearance'] = Sanitizer::appearance($input['appearance']);
        }
        $watermark = $this->previewNeedsWatermark();
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $html = CoverLetterTemplate::buildHtml($resume, $letter);
        $output = RenderSlot::run(fn(): string => $this->pdf->generateHtml($html, $watermark));
        Http::completeSuccess();
        header('Content-Type: application/pdf');
        header('X-Document-Revision: ' . $this->pdfRevision($html));
        header('Content-Disposition: inline; filename="Cover-letter.pdf"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($output));
        echo $output;
        exit;
    }

    private function requireDocumentContacts(array $resume): void
    {
        $personal = Sanitizer::sanitizeSection('personal', $resume['personal'] ?? []);
        if (trim((string) ($personal['fullName'] ?? '')) === ''
            || !filter_var((string) ($personal['email'] ?? ''), FILTER_VALIDATE_EMAIL)
            || trim((string) ($personal['phone'] ?? '')) === '') {
            Http::json(['success'=>false,'message'=>'Add your full name, a valid email and phone number in Personal before downloading.'], 422);
        }
    }

    private function generatePdf(int $id): never
    {
        RateLimiter::enforce('pdf', (string) Session::userId(), 20, 60);
        $row = $this->resumeOr404($id);
        $resume = $row['resume_data'];
        $this->requireDocumentContacts($resume);
        try{(new \ReGen\TemplateAccess($this->db))->assertExport(Session::userId(),$resume['templateId']??'classic');}catch(\ReGen\TemplateAccessDenied $error){$this->templateAccessError($error);}
        $html = ResumeTemplate::buildHtml($resume);
        $revision = $this->pdfRevision($html, true);
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $output = RenderSlot::run(fn(): string => $this->pdf->generateHtml($html));
        $this->completeDocumentDownload($resume);
        header('Content-Type: application/pdf');
        header('X-Document-Revision: ' . $revision);
        header('Content-Disposition: attachment; filename="' . \ReGen\ResumeWriting::filename($resume) . '"');
        header('Content-Length: ' . strlen($output));
        echo $output;
        exit;
    }

    private function previewDocument(int $id, bool $draft): never
    {
        RateLimiter::enforce('pdf-preview', (string) Session::userId(), 40, 60);
        $row = $this->resumeOr404($id);
        $resume = is_array($row['resume_data']) ? $row['resume_data'] : [];
        if ($draft) {
            $incoming = Http::jsonBody()['resumeData'] ?? null;
            if (!is_array($incoming)) Http::json(['success'=>false,'message'=>'Invalid preview data.'], 400);
            if(isset($incoming['templateId'])&&$incoming['templateId']!==($resume['templateId']??'classic'))Http::json(['success'=>false,'code'=>'TEMPLATE_NOT_APPLIED','message'=>'Apply an eligible template before previewing your resume in that design.'],403);
            $personal = array_replace($resume['personal'] ?? [], is_array($incoming['personal'] ?? null) ? $incoming['personal'] : []);
            // DRAFT PREVIEWS MAY USE ONLY THE USER'S VALIDATED, UPLOADED PHOTO.
            $personal['photoBase64'] = $resume['personal']['photoBase64'] ?? '';
            $personal['photoPath'] = '';
            $resume = array_replace($resume, $incoming);
            $resume['personal'] = $personal;
        }
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        $html = ResumeTemplate::buildHtml($resume);
        $output = RenderSlot::run(fn(): string => $this->pdf->generateHtml($html,$this->previewNeedsWatermark()));
        Http::completeSuccess();
        header('Content-Type: application/pdf');
        header('X-Document-Revision: ' . $this->pdfRevision($html));
        header('Content-Disposition: inline; filename="Resume.pdf"');
        header('Cache-Control: private, no-store');
        header('Content-Length: ' . strlen($output));
        echo $output;
        exit;
    }

    private function preview(int $id): never
    {
        $this->resumeOr404($id);
        Http::redirect('/api/pdf/'.$id.'/document');
    }

    private function previewDraft(int $id): never
    {
        $this->previewDocument($id,true);
    }

    private function previewNeedsWatermark(): bool
    {
        $price=(new \ReGen\FeaturePricing($this->db))->all(Session::userId())['pdf_download'];
        return $price['mode']!=='free'&&!$price['unlocked'];
    }

    private function pdfRevision(string $html, bool $download = false): string
    {
        // Check the print content before watermarking or settling a download use.
        $revision = hash('sha256', $html);
        $expected = $_SERVER['HTTP_X_DOCUMENT_REVISION'] ?? '';
        if ($download && $expected !== '' && !hash_equals($revision, $expected)) {
            Http::json(['success'=>false, 'code'=>'DOCUMENT_CHANGED', 'message'=>\ReGen\InterfaceText::text('review.documentChanged')], 409);
        }
        return $revision;
    }

    private function completeDocumentDownload(array $resume): void
    {
        $this->db->beginTransaction();
        try {
            (new \ReGen\BonusCreditService($this->db))->lock(Session::userId());
            (new \ReGen\TemplateAccess($this->db))->assertExport(Session::userId(),$resume['templateId']??'classic');
            Http::completeSuccess();
            $this->db->commit();
        }catch(\ReGen\TemplateAccessDenied $error){if($this->db->inTransaction())$this->db->rollBack();$this->templateAccessError($error);}
        catch(\Throwable $error){if($this->db->inTransaction())$this->db->rollBack();throw $error;}
    }
}
