<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli-server' || !isset($root,$fixtureDatabase,$base)
    || !preg_match('/^regen_store_http_[a-f0-9]{12}$/D',$fixtureDatabase)) {http_response_code(404);exit;}
$path=(string)parse_url($_SERVER['REQUEST_URI'],PHP_URL_PATH);
if (preg_match('#^/(?:css|js|img|fonts|lib|samples)/#',$path) && is_file($root . '/public' . $path)) return false;
if (in_array($path,['/favicon.svg','/favicon.ico','/manifest.webmanifest','/sw.js'],true)) return false;
require $root . '/vendor/autoload.php';
ReGen\Config::load(getenv('REGEN_HTTP_FIXTURE_CONFIG') ?: $root);
$property=new ReflectionProperty(ReGen\Config::class,'values');
$mail = isset($mailSinkPort) && is_int($mailSinkPort) && $mailSinkPort > 1024 && $mailSinkPort <= 65535 ? [
    'mail.transport'=>'smtp','mail.smtp_host'=>'127.0.0.1','mail.smtp_port'=>$mailSinkPort,'mail.smtp_encryption'=>'none',
    'mail.smtp_username'=>'fixture','mail.smtp_password'=>'local-test-only','mail.from_email'=>'mail@qa.regen.local','mail.reply_to'=>'',
] : ['mail.transport'=>'disabled','mail.smtp_host'=>''];
$property->setValue(null,array_replace($property->getValue(),[
    'db.name'=>$fixtureDatabase,'app.env'=>'testing','app.url'=>$base,'session.name'=>'regen_store_http','session.driver'=>'database',
    'openai.api_key'=>'','google.client_id'=>'',
    'recaptcha.site_key'=>'','recaptcha.secret_key'=>'','realtime.transport'=>'poll',
    'hitpay.mode'=>'disabled','hitpay.api_key'=>'','hitpay.sandbox_salt'=>$hitpayWebhookSalt??'','hitpay.live_salt'=>'',
    'mochi.enabled'=>$mockMochi ?? false,
],$mail));
set_exception_handler(static function(Throwable $error):void {ReGen\Http::json(['success'=>false,'message'=>$error->getMessage()],500);});
ReGen\Http::applySecurityHeaders();
ReGen\PublicSite::dispatch($root);
if (ReGen\Http::contentLength()>33554432) ReGen\Http::json(['success'=>false,'message'=>'Upload too large.'],413);
$db=ReGen\Database::connection();
ReGen\Session::start($db);
ReGen\RealtimeEndpoint::dispatch($db,$root);
$coach = null;
if ($mockMochi ?? false) {
    $transport = static function (array $payload): array {
        $input = json_decode(is_array($payload['input'] ?? null) ? ($payload['input'][0]['content'] ?? '') : ($payload['input'] ?? ''), true);
        if (($payload['model'] ?? '') !== 'gpt-6-luna' || ($payload['store'] ?? null) !== false) {
            return ['status'=>400];
        }
        if (isset($input['fields_by_section'])) {
            $message = $input['message'];
            $quote = static fn(string $field, string $value, string $evidence): array => ['field'=>$field,'value'=>$value,'quote'=>$evidence];
            if (isset($input['shared_writing'], $input['resume_data']) || isset($input['fields_by_section']['personal'])) return ['status'=>422];
            if ($message === 'agent provider busy') return ['status'=>429];
            if ($message === 'Prepare a support ticket about my PDF button not responding.') {
                if (!is_array($payload['input'])) {
                    return ['status'=>200,'body'=>json_encode(['output'=>[[
                        'type'=>'function_call','call_id'=>'call_fixture_ticket','name'=>'prepare_support_ticket',
                        'arguments'=>json_encode(['category'=>'resume','subject'=>'PDF download button does not respond',
                            'body'=>'I clicked Download PDF. The button did not respond.']),
                    ]]])];
                }
                $last = end($payload['input']);
                if (empty(json_decode($last['output'], true)['ok'])) return ['status'=>422];
            }
            $context = implode("\n", array_column(array_filter($input['history'], static fn(array $turn): bool => $turn['role'] === 'user'), 'text'));
            $passages = $input['editable_saved_passages'] ?? [];
            $teaching = array_filter($passages, static fn(array $passage): bool =>
                $passage['section'] === 'additional' && $passage['label'] === 'Teaching Experience · 1');
            $teachingId = array_key_first($teaching);
            if (str_contains(json_encode($passages),'example.com') || ($teachingId && isset($teaching[$teachingId]['path']))) return ['status'=>422];
            $workHistory = str_contains($message . "\n" . $context, 'cedar coffee batu berendam');
            if ($workHistory && ($input['today_in_malaysia'] ?? '') !== (new DateTimeImmutable('now',new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d')) {
                return ['status'=>422];
            }
            $reply = match (true) {
                $message === 'Prepare a support ticket about my PDF button not responding.' => [
                    'reply'=>'The support draft is ready for review.', 'kind'=>'advice', 'section'=>'', 'fields'=>[],
                ],
                str_contains($message,'99 speedmart batu berendam ni') => [
                    'reply'=>'Semak draf pengalaman ini.', 'kind'=>'proposal', 'section'=>'experience',
                    'task_mode'=>'new', 'suggested_bullets'=>['Processed customer purchases at the checkout.'],
                    'fields'=>[$quote('jobTitle','Cashier','cashier'),$quote('company','99 Speedmart','99 speedmart'),
                        $quote('employmentType','Part-time','part time cashier'),$quote('location','Batu Berendam','batu berendam')],
                ],
                $message === 'eh sebenarnya bulan 4 start' || $message === 'bulan 3 start, bulan 5 tamat, tahun 2026' => [
                    'reply'=>'Bulan apakah kerja ini bermula dan tamat?', 'kind'=>'question', 'section'=>'experience',
                    'fields'=>[], 'task_mode'=>'continue','clarification_fields'=>['startDate','endDate'],
                ],
                $message === 'Buat surat baru untuk Software Engineer di Contoh Systems.' => [
                    'reply'=>'Butiran permohonan sudah sedia untuk semakan.', 'kind'=>'proposal', 'section'=>'letter',
                    'task_mode'=>'new','fields'=>[$quote('role','Software Engineer','Software Engineer'),
                        $quote('company','Contoh Systems','Contoh Systems')],
                ],
                $message === 'Change the cashier start date to February 2026.' => [
                    'reply'=>'Review the new start date.', 'kind'=>'proposal', 'section'=>'experience',
                    'revision_id'=>array_key_first(array_filter($input['editable_saved_records'] ?? [],
                        static fn(array $item): bool => str_contains($item['label'],'Cashier'))) ?? '',
                    'fields'=>[$quote('startDate','2026-02','February 2026')],
                ],
                $message === 'I built the check-in flow in PHP.' && ($input['recent_conversation_task'] ?? '') === 'projects'
                    && str_contains($context,'the project called ABD System') => [
                    'reply'=>'Here is the ABD System project for review.', 'kind'=>'proposal', 'section'=>'projects',
                    'fields'=>[$quote('title','ABD System','ABD System'),$quote('bullets','Built the check-in flow in PHP.','built the check-in flow in PHP')],
                ],
                $message === 'I gave a lightning talk about accessibility at a meetup.' => [
                    'reply'=>'Would you like to list the talk under More sections as a presentation?', 'kind'=>'question','section'=>'additional','fields'=>[],
                ],
                $message === 'Can you improve my teaching experience?' && !$teachingId => [
                    'reply'=>'Turn on saved documents or paste the point you want to improve.', 'kind'=>'question', 'section'=>'', 'fields'=>[],
                ],
                $message === 'Can you improve my teaching experience?' && $teachingId => [
                    'reply'=>'Do you mean your Teaching Assistant role or the Teaching Experience section?', 'kind'=>'question', 'section'=>'', 'fields'=>[],
                ],
                $message === 'The first point under Teaching Experience, please.' && $teachingId
                    && $input['page'] === 'store' && str_contains($context,'Can you improve my teaching experience?') => [
                    'reply'=>'Here’s a clearer first teaching point.', 'kind'=>'proposal', 'section'=>'additional','revision_id'=>$teachingId,
                    'fields'=>[$quote('items','Helped pupils practise working with fractions.','Helped pupils practise fractions.')],
                ],
                $message === 'agent uses a wrong passage' => [
                    'reply'=>'Review this change.', 'kind'=>'proposal', 'section'=>'experience','revision_id'=>$teachingId ?? 'experience.invalid',
                    'fields'=>[$quote('bullets','Taught pupils how to work with fractions.','Helped pupils practise fractions.')],
                ],
                ($input['matched_employer_site']['location'] ?? '') === 'Batu Berendam, Melaka'
                    && str_contains($context, 'bina stock dashboard untuk warehouse') => [
                    'reply'=>'Semak draf pengalaman ini.', 'kind'=>'proposal', 'section'=>'experience','fields'=>[
                        $quote('bullets','Built a stock dashboard for the warehouse.','bina stock dashboard untuk warehouse'),
                    ],
                ],
                $workHistory => ['reply'=>'Dah siap draf pengalaman. Semak nama majikan dan butiran sebelum simpan.', 'kind'=>'proposal', 'section'=>'experience','fields'=>[
                    $quote('company','Cedar Coffee','cedar coffee batu berendam'),
                    $quote('location','Batu Berendam','batu berendam'),
                    $quote('employmentType','part time','part time barista'),
                    $quote('startDate','09/2025','09/2025'),
                    $quote('endDate','10/2025','10/2025'),
                    $quote('bullets',"Served customers.\nPrepared drinks from the menu and adjusted orders to customer requests.\nHandled routine branch chores.",
                        'layan customer, buat air based on menu and client need, pastu handle the branch chores'),
                ]],
                str_contains($message, 'March 2026') => ['reply'=>'Ini pengalaman kerja. Semak nama majikan sebelum tambah.', 'kind'=>'proposal', 'section'=>'experience','fields'=>[
                    $quote('jobTitle','Web Developer Intern','Web Developer Intern'),
                    $quote('company','Fixture Semiconductor Sdn Bhd','Fixture Semiconductor Sdn Bhd'),
                    $quote('location','Melaka','Melaka'), $quote('locationCountry','Malaysia','Malaysia'),
                    $quote('employmentType','Internship','Web Developer Intern'),
                    $quote('startDate','2026-03','March 2026'), $quote('endDate','2026-08','Ogos 2026'),
                ]],
                str_contains($message, 'built an inventory dashboard') && str_contains($context, 'summary') => [
                    'reply'=>'Dah ada detail. Semak draf ini.', 'kind'=>'proposal', 'section'=>'summary','fields'=>[
                        $quote('summary','Web development candidate who built an inventory dashboard.','built an inventory dashboard'),
                    ],
                ],
                str_contains($message, 'wrote stock reports') => [
                    'reply'=>'Semak isi surat ini.', 'kind'=>'proposal', 'section'=>'letter','fields'=>[
                        $quote('body',"I am applying for the Operations Intern role.\n\nI wrote stock reports for the warehouse.",'wrote stock reports'),
                    ],
                ],
                str_contains($message, 'trained the warehouse team') => [
                    'reply'=>'Semak versi baharu ini.', 'kind'=>'proposal', 'section'=>'letter','fields'=>[
                        $quote('body',"I am applying for the Operations Intern role.\n\nI trained the warehouse team.",'trained the warehouse team'),
                    ],
                ],
                default => ['reply'=>'What role are you targeting?', 'kind'=>'question', 'section'=>'summary','fields'=>[]],
            } + ['revision_id'=>''];
        } elseif (isset($input['fields'], $input['candidate_notes'])) {
            $proposals = [];
            foreach ($input['fields'] as $field) {
                if ($field['entry'] > 1) continue;
                $proposal = match ($field['field']) {
                    'Actual role title' => ['text'=>'Inventory Intern','evidence'=>['Inventory Intern']],
                    'Employer name' => ['text'=>'Example Supply','evidence'=>['Example Supply']],
                    'Work experience bullets' => ['text'=>'Prepared weekly stock reports for the warehouse.','evidence'=>['prepared weekly stock reports for the warehouse']],
                    default => null,
                };
                if ($proposal !== null) $proposals[] = ['index'=>$field['index'], ...$proposal];
            }
            $reply = ['reply'=>'Review the proposed drafts.', 'proposals'=>$proposals];
        } elseif (($input['conversation_mode'] ?? false) === true) {
            if (($input['workspace_page'] ?? '') !== 'cover-letters'
                || isset($input['shared_writing']) || isset($input['saved_professional_details'])) return ['status'=>422];
            $reply = ['reply'=>'Practise one example aloud — then take a break.', 'mood'=>'bright','scope'=>'play','kind'=>'advice',
                'suggestion'=>'','paragraphs'=>[],'evidence'=>[]];
        } elseif (isset($input['current_message'])) {
            if ($input['current_message'] === 'Polish my resume: check rate limit') return ['status'=>429];
            if (str_contains($input['current_message'],'Use my saved resume.')
                && (!isset($input['saved_professional_details']) || str_contains(json_encode($input['saved_professional_details']),'@qa.regen.local'))) return ['status'=>422];
            if (($input['workspace_page'] ?? '') !== 'builder' || ($input['resume_section'] ?? '') !== 'projects'
                || ($input['coaching_preferences']['nickname'] ?? '') !== 'Ari'
                || ($input['coaching_preferences']['goal'] ?? '') !== 'Design internship'
                || isset($input['shared_writing'])) return ['status'=>422];
            $reply = $input['current_message']==='Can you help me with this part?'
                ? ['reply'=>'Which part of the project did you personally build?', 'mood'=>'curious','scope'=>'resume','kind'=>'question']
                : ['reply'=>'That sounds tough, Ari. Pick one contribution that fits the next role.', 'mood'=>'sad','scope'=>'resume','kind'=>'advice'];
            $reply += ['suggestion'=>'','paragraphs'=>[],'evidence'=>[]];
        } else {
            $excerpt = $input['excerpt'] ?? '';
            if (($input['field'] ?? '') !== 'Project contribution bullets' || str_contains($excerpt, 'person@example.com')
                || !str_contains($excerpt, '[private]')) return ['status'=>422];
            $reply = ['comment'=>'What changed after the team started using it?', 'mood'=>'curious'];
        }
        return ['status'=>200, 'body'=>json_encode([
            'status'=>'completed', 'output'=>[['type'=>'message', 'content'=>[['type'=>'output_text', 'text'=>json_encode($reply)]]]],
        ])];
    };
    $coach = new ReGen\MochiCoach(new ReGen\OpenAIService('fixture-key', ReGen\MochiCoach::DEFAULT_MODEL, $transport));
}
(new ReGen\Application($db,$root,$coach))->run();
