<?php
declare(strict_types=1);

namespace ReGen\Admin;

use PDO;
use ReGen\{CoverLetterRepository, CoverLetterTemplate, ResumeTemplate, Sanitizer, TemplateAccess, TemplateAccessDenied, TemplateCatalog};

/** Read-only support view of one user's saved resume or cover letter, with the reasons it may not work for them. */
final class UserDocuments
{
    public function __construct(private readonly PDO $db) {}

    /** @return array{id:int,kind:string,title:string,template:string,updatedAt:string,resume:array,letter:?array,primary:bool} */
    public function find(int $userId, string $kind, int $id): array
    {
        $letter = null;
        if ($kind === 'letters') {
            $letter = (new CoverLetterRepository($this->db))->get($id, $userId) ?? throw new \OutOfBoundsException('Cover letter not found.');
            $row = $this->resume($userId, (int) $letter['resume_id']) ?? throw new \OutOfBoundsException('The resume behind this cover letter no longer exists.');
        } else {
            $row = $this->resume($userId, $id) ?? throw new \OutOfBoundsException('Resume not found.');
        }
        $data = json_decode((string) $row['resume_data'], true, 512, JSON_THROW_ON_ERROR);
        $latest = $this->db->prepare('SELECT id FROM resumes WHERE user_id=? ORDER BY updated_at DESC,id DESC LIMIT 1');
        $latest->execute([$userId]);
        $templateId = (string) ($data['templateId'] ?? 'classic');
        return [
            'id' => $id, 'kind' => $kind,
            'title' => $letter === null ? (string) $row['title'] : trim(implode(' · ', array_filter([(string) $letter['role'], (string) $letter['company']]))),
            'template' => TemplateCatalog::get($templateId)['name'],
            'updatedAt' => (string) ($letter['updated_at'] ?? $row['updated_at']),
            'resume' => $data, 'letter' => $letter, 'primary' => (int) $latest->fetchColumn() === (int) $row['id'],
        ];
    }

    public function html(array $document): string
    {
        return $document['letter'] === null ? ResumeTemplate::buildHtml($document['resume']) : CoverLetterTemplate::buildHtml($document['resume'], $document['letter']);
    }

    /** @return list<array{level:string,text:string}> What would stop or weaken this document. Empty means nothing was found. */
    public function checks(int $userId, array $document, bool $malay): array
    {
        $found = [];
        $add = static function (string $level, string $en, string $ms) use (&$found, $malay): void {
            $found[] = ['level' => $level, 'text' => $malay ? $ms : $en];
        };
        $resume = $document['resume'];
        $personal = Sanitizer::sanitizeSection('personal', $resume['personal'] ?? []);
        // The same three fields the download requires.
        if (trim((string) ($personal['fullName'] ?? '')) === '') $add('danger', 'Download is blocked: the full name is missing.', 'Muat turun disekat: nama penuh tiada.');
        if (!filter_var((string) ($personal['email'] ?? ''), FILTER_VALIDATE_EMAIL)) $add('danger', 'Download is blocked: a valid email address is missing.', 'Muat turun disekat: alamat e-mel yang sah tiada.');
        if (trim((string) ($personal['phone'] ?? '')) === '') $add('danger', 'Download is blocked: the phone number is missing.', 'Muat turun disekat: nombor telefon tiada.');
        try {
            (new TemplateAccess($this->db))->assertExport($userId, (string) ($resume['templateId'] ?? 'classic'));
        } catch (TemplateAccessDenied) {
            $add('danger', 'Download is blocked: this design is not included in the user\'s template access.', 'Muat turun disekat: reka bentuk ini tidak termasuk dalam akses pengguna.');
        }
        if ($document['letter'] !== null) {
            if (trim((string) ($document['letter']['body'] ?? '')) === '') $add('danger', 'Download is blocked: the letter has no text.', 'Muat turun disekat: surat tiada teks.');
            if (trim((string) $document['letter']['company']) === '' || trim((string) $document['letter']['role']) === '') $add('warning', 'The company or job title is empty.', 'Nama syarikat atau jawatan kosong.');
            if (!$document['primary']) $add('danger', 'The user cannot open this letter: it belongs to an earlier resume.', 'Pengguna tidak boleh membuka surat ini: ia milik resume terdahulu.');
        } else {
            if (empty($resume['experience']) && empty($resume['projects'])) $add('warning', 'No work experience or project has been added.', 'Tiada pengalaman kerja atau projek ditambah.');
            if (empty($resume['education'])) $add('warning', 'No education has been added.', 'Tiada pendidikan ditambah.');
            if (empty($resume['summary'])) $add('info', 'There is no summary.', 'Tiada ringkasan.');
        }
        return $found;
    }

    private function resume(int $userId, int $resumeId): ?array
    {
        $query = $this->db->prepare('SELECT id,title,resume_data,updated_at FROM resumes WHERE id=? AND user_id=?');
        $query->execute([$resumeId, $userId]);
        return $query->fetch() ?: null;
    }
}
