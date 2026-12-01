<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') exit;
$root = dirname(__DIR__);
require $root . '/vendor/autoload.php';
require __DIR__ . '/fixtures/StoreHttpFixture.php';

use ReGen\{Config,CoverLetterRepository,MochiAgent,MochiCareerDates,MochiCoach,MochiDocumentActions,MochiEmployerLookup,MochiResumeIntake,MochiSavedContext,OpenAIService,PackageAccess,ResumeRepository,TokenStore,UserRepository};
use ReGen\{MochiDraftTerms,MochiPolicy,MochiWorkspaceIntent};

$checks = 0;
$check = static function (bool $ok, string $message) use (&$checks): void {
    $checks++;
    if (!$ok) throw new RuntimeException($message);
};
$field = static fn(string $name, string $value, string $quote): array => ['field'=>$name,'value'=>$value,'quote'=>$quote];
$experience = [
    $field('jobTitle','Web Developer Intern','web developer intern'),
    $field('company','Fixture Semiconductor Sdn Bhd','Fixture Semiconductor Sdn Bhd'),
    $field('startDate','2026-03','Mac 2026'),
    $field('endDate','2026-08','Ogos 2026'),
];
$source = ['web developer intern, Fixture Semiconductor Sdn Bhd, Mac 2026 sampai Ogos 2026'];
$proposal = ['section'=>'experience','fields'=>$experience];
$check(MochiAgent::proposal($proposal,$source)['fields']['endDate'] === '2026-08','Normalize candidate-supplied Malay months.');
$check(MochiAgent::proposal(array_replace($proposal,['section'=>'personal']),$source) === null,'Personal details cannot become an action.');
$check(MochiAgent::proposal(['section'=>'experience','fields'=>array_slice($experience,0,3)],$source) === null,'Experience needs a confirmed end date or current status.');
$check(MochiAgent::proposal(['section'=>'experience','fields'=>array_replace($experience,[1=>$field('company','Fixture Corporation','Fixture Semiconductor Sdn Bhd')])],$source) === null,'Never silently correct a legal company name.');
$check(MochiAgent::proposal(['section'=>'experience','fields'=>array_replace($experience,[3=>$field('endDate','2026-12','Ogos 2026')])],$source) === null,'A normalized date must match its quoted evidence.');
$check(MochiAgent::proposal(['section'=>'summary','fields'=>[$field('summary','Saya membangunkan sebuah dashboard.','built a dashboard')]],['I built a dashboard']) === null,'Reject Malay draft prose.');
$check(MochiAgent::proposal(['section'=>'summary','fields'=>[$field('summary','Built a dashboard that reduced reporting time by 40%.','built a dashboard')]],['I built a dashboard']) === null,'Reject unsupported metrics.');
$check(MochiAgent::proposal(['section'=>'education','fields'=>[$field('degree','Diploma in IT','Diploma in IT'),$field('institution','Fixture College','Fixture College')]],['Diploma in IT at Fixture College']) !== null,'Education uses its studio field names.');
$rojakWork = 'aku pernah kerja dekat cedar coffee batu berendam as part time barista, kerja aku dekat sana layan customer, buat air based on menu and client need, pastu handle the branch chores, aku kerja dari 09/2026 sampai 10/2026';
$rojakSkills = 'aku ade html, css, visual basic 6, and vscode skiils,';
$workFacts = MochiResumeIntake::experience($rojakWork, []);
$check($workFacts['fields']['startDate'] === '2026-09' && $workFacts['fields']['endDate'] === '2026-10'
    && $workFacts['fields']['jobTitle'] === 'Barista' && $workFacts['fields']['employmentType'] === 'Part-time',
    'Recognize explicit part-time work and numeric dates in mixed Malay and English.');
$skillFields = ['technical'=>"HTML\nCSS\nVisual Basic 6", 'software'=>'VS Code'];
$check(MochiResumeIntake::skills($rojakSkills,[])['fields'] === $skillFields,'A named skills list is sufficient to draft.');
$check(MochiResumeIntake::skills('yes',[$rojakSkills,'belajar'])['fields'] === $skillFields,'A short answer resolves the original skill list.');
$check(MochiResumeIntake::skills("I don't know HTML, CSS",[]) === null
    && MochiResumeIntake::skills('I have HTML and a diploma',[]) === null,'Never infer skills from a denial or an ambiguous list.');
$check(MochiAgent::proposal(['section'=>'skills','fields'=>[$field('software','VS Code','vscode')]],[$rojakSkills])['fields']['software'] === 'VS Code',
    'Accept the documented display name of a user-supplied tool.');
$check(MochiAgent::proposal(['section'=>'skills','fields'=>[$field('software','VS Code','codecademy')]],['I use codecademy.']) === null,
    'Reject skills that appear only as part of another name.');
$model = new OpenAIService('fixture-key', 'gpt-6-luna', static function (array $payload) use ($check): array {
    $context = json_decode($payload['input'],true,flags:JSON_THROW_ON_ERROR);
    $check($context['today_in_malaysia'] === (new DateTimeImmutable('now',new DateTimeZone('Asia/Kuala_Lumpur')))->format('Y-m-d'),
        'Send a trusted current date in the candidate timezone.');
    $response = json_encode(['kind'=>'question','section'=>'experience','reply'=>'Are those dates in the future?','fields'=>[]],JSON_THROW_ON_ERROR);
    return ['status'=>200,'body'=>json_encode(['status'=>'completed','output'=>[['type'=>'message','content'=>[['type'=>'output_text','text'=>$response]]]]],JSON_THROW_ON_ERROR)];
});
$input = ['message'=>$rojakWork,'history'=>[],'screen'=>'builder','section'=>'experience','focus'=>null];
$fallback = (new MochiAgent($model))->respond($input,[],1);
$check($fallback['kind'] === 'proposal' && $fallback['agentDraft']['fields']['startDate'] === '2026-09',
    'Complete work facts still reach review if the model asks an unnecessary date question.');
$tiWork = 'I have been working at texas intrument, for web developer intern role dari Mac 2026 sampai August 2026';
$tiQuestion = (new MochiAgent($model))->respond(array_replace($input,['message'=>$tiWork,'screen'=>'profile']),[],1);
$check($tiQuestion['kind'] === 'question' && str_contains($tiQuestion['reply'],'Batu Berendam') && !isset($tiQuestion['agentDraft']),
    'An ambiguous employer gets one site question with no draft.');
$check(MochiEmployerLookup::resolve('texas instrument',[],true)['site'] === null
    && MochiEmployerLookup::resolve('texas instrument',[],false) === null
    && MochiEmployerLookup::resolve('texas batu berendam',['texas instrument'],true)['site']['company'] === 'Texas Instruments',
    'A company-only reply in Experience is contextual and keeps its site follow-up.');
$tiDraft = (new MochiAgent($model))->respond(array_replace($input,[
    'message'=>'texas batu berendam',
    'history'=>[['role'=>'user','text'=>$tiWork],['role'=>'assistant','text'=>$tiQuestion['reply']]],
]),[],1)['agentDraft'];
$check($tiDraft['fields']['company'] === 'Texas Instruments' && $tiDraft['fields']['location'] === 'Batu Berendam, Melaka'
    && $tiDraft['fields']['jobTitle'] === 'Web Developer Intern'
    && $tiDraft['fields']['startDate'] === '2026-03' && $tiDraft['fields']['endDate'] === '2026-08'
    && $tiDraft['employerSite']['usesPublicName'] && str_starts_with($tiDraft['employerSite']['source'],'https://www.ti.com/'),
    'A short site reply resolves the public company name and preserves the original dates.');
$check(MochiEmployerLookup::resolve('Kuala Lumpur',[$tiWork])['site']['location'] === 'Kuala Lumpur'
    && MochiEmployerLookup::resolve('Batu Berendam',['I applied to Texas Instruments for an internship.']) === null,
    'Employer lookup distinguishes the two sites and does not convert an application into employment.');
$check(MochiEmployerLookup::resolve('I worked at Texas Instruments as a developer and later studied in Melaka.',[])['site'] === null,
    'Do not use a location supplied for an unrelated activity as the employer location.');
$legalName = 'Texas Instruments Electronics Malaysia Sdn. Bhd.';
$check(MochiEmployerLookup::resolve("I worked at $legalName in Batu Berendam.",[])['site']['company'] === $legalName,
    'Preserve the legal name when the candidate supplies it.');
$now = new DateTimeImmutable('2026-11-28T17:15:00+00:00');
$period = MochiCareerDates::context(['09/2026–10/2026'], $now);
$wrongDates = 'Tempoh itu masih akan datang berbanding hari ini, 29/11/2026. Adakah tahun yang betul 2025?';
$check($period['today_in_malaysia'] === '2026-11-29' && $period['candidate_periods'][0] === [
    'startDate'=>'2026-09','endDate'=>'2026-10','status'=>'ended',
] && MochiCareerDates::contradicts($wrongDates,$period),'Reproduce the exact contradictory date reply with a Malaysian clock across UTC midnight.');
$check(MochiCareerDates::context(['Dec 2026 through Jan 2027'],$now)['candidate_periods'][0]['status'] === 'future_start'
    && MochiCareerDates::context(['Sep 2026 hingga sekarang'],$now)['candidate_periods'][0]['status'] === 'ongoing'
    && MochiCareerDates::context(['2026-10-2026-09'],$now)['candidate_periods'][0]['status'] === 'reversed',
    'Distinguish upcoming, ongoing and reversed dates.');
$check(MochiCoach::redact('2026-09 - 2026-10') === '2026-09 - 2026-10'
    && MochiCoach::redact('Call +60123456789') === 'Call [private]',
    'Date-range preservation does not reveal phone numbers.');
$zusWork = 'aku pernah kerja dekat zus coffe as part time barista, layan customer dan buat minuman 09/2026–10/2026';
$zus = MochiResumeIntake::experience($zusWork,[]);
$check($zus['fields']['company'] === 'ZUS Coffee' && $zus['fields']['jobTitle'] === 'Barista'
    && $zus['fields']['endDate'] === '2026-10','Get the public display name, role and compact range from one work message.');
$corrected = MochiResumeIntake::experience('Actually 09/2026–10/2026', ['I worked at ZUS Coffee as a barista from 09/2025 to 10/2025.']);
$check($corrected['fields']['company'] === 'ZUS Coffee' && $corrected['fields']['startDate'] === '2026-09',
    'A short date correction updates the active entry without losing the employer.');
$newSkills = MochiResumeIntake::skills('aku ade javascrpt, reactjs, and visual studio cod skills',[]);
$check($newSkills['fields'] === ['technical'=>"JavaScript\nReact",'software'=>'VS Code']
    && MochiAgent::proposal(['section'=>'skills','fields'=>[$field('technical','JavaScript','Java')]],['I use Java']) === null,
    'Correct skill spelling and keep Java distinct from JavaScript.');
$education = MochiAgent::proposal(['section'=>'education','fields'=>[
    $field('degree','diploma in software developement','diploma in software developement'),
    $field('institution','UTeM','UTeM'),
    $field('startDate','Sept 2024','Sept 2024'),
    $field('endDate','Ogos 2027','Ogos 2027'),
]],['Diploma in Software Developement at UTeM, Sept 2024 to Ogos 2027']);
$check($education['fields'] === ['degree'=>'Diploma in Software Development','institution'=>'Universiti Teknikal Malaysia Melaka',
    'startDate'=>'2024-09','endDate'=>'2027-08'],'Use the education directory and preserve expected study dates.');
$check(MochiAgent::proposal(['section'=>'education','fields'=>[
    $field('degree','Diploma in IT','Diploma in IT'), $field('institution','Universiti Teknologi Malaysia (Kuala Lumpur)','UTM'),
]],['Diploma in IT at UTM']) === null,'An institution acronym does not confirm a campus.');
$educationRanges = 'untuk spm yang aku ingat 2016-01 habis 2020-12, untuk diploma 2021-08 habis 2024-03';
$savedEducation = [
    ['degree'=>'Sijil Pelajaran Malaysia','institution'=>'SMK Contoh','startDate'=>'','endDate'=>'','cgpa'=>'A'],
    ['degree'=>'Diploma in Information Technology','institution'=>'Fixture Polytechnic','startDate'=>'','endDate'=>'','cgpa'=>'3.45'],
];
$educationHistory = [
    ['role'=>'user','text'=>'okay jom update eductaion'],
    ['role'=>'assistant','text'=>'Which dates do you remember?'],
    ['role'=>'user','text'=>'tak ingat'],
    ['role'=>'user','text'=>$educationRanges],
    ['role'=>'assistant','text'=>'Apakah nama penuh kelayakan anda?'],
    ['role'=>'user','text'=>'pergi ke education dulu'],
];
$educationInput = MochiCoach::chatInput(['intent'=>'agent','screen'=>'builder','section'=>'education',
    'message'=>'ye bertul, masukkan je jan','history'=>$educationHistory,'useSavedResume'=>true]);
$neverCalled = new OpenAIService('fixture-key','gpt-6-luna',static function (): never {
    throw new RuntimeException('Complete saved education updates should not ask the model for another answer.');
});
$educationReply = (new MochiAgent($neverCalled))->respond($educationInput + ['savedResume'=>['education'=>$savedEducation]],[],1);
$dateEntries = array_column($educationReply['agentDraft']['entries'],'fields');
$check($educationReply['kind']==='proposal' && $educationReply['agentDraft']['updateEducationDates']
    && array_column($dateEntries,'startDate')===['2016-01','2021-08']
    && array_column($dateEntries,'endDate')===['2020-12','2024-03'],
    'Both supplied periods are matched on confirmation without another question or a model call.');
$batch = MochiAgent::proposal(['section'=>'education','fields'=>[],'education_entries'=>[
    [$field('degree','Sijil Pelajaran Malaysia','Sijil Pelajaran Malaysia'),$field('institution','SMK Contoh','SMK Contoh')],
    [$field('degree','Diploma in IT','Diploma in IT'),$field('institution','Fixture College','Fixture College')],
]],['Sijil Pelajaran Malaysia at SMK Contoh. Diploma in IT at Fixture College.']);
$check(count($batch['entries'])===2 && !isset($batch['entries'][0]['fields']['startDate']),
    'New Education entries can be proposed together without guessing unknown study dates.');
$check(MochiAgent::proposal(['section'=>'education','fields'=>[],'education_entries'=>[
    [$field('degree','Diploma in IT','Diploma in IT'),$field('institution','Fixture College','Fixture College')],
    [$field('degree','Invented Degree','Invented Degree'),$field('institution','Fixture College','Fixture College')],
]],['Diploma in IT at Fixture College.'])===null,'Reject the full batch if any qualification lacks evidence.');
$project = MochiAgent::proposal(['section'=>'projects','fields'=>[
    $field('title','inventory dashbaord','inventory dashbaord'),
    $field('bullets','Built an inventory dashboard in Excel used by 12 colleagues.','inventory dashbaord') + [
        'related_quotes'=>['dalam Excel','12 colleagues'],
    ],
]],['bina inventory dashbaord dalam Excel','12 colleagues guna']);
$check($project['fields']['title'] === 'Inventory Dashboard'
    && str_contains($project['fields']['bullets'],'12 colleagues'),'Polish a project and use evidence across turns.');
$check(MochiAgent::proposal(['section'=>'projects','fields'=>[
    $field('title','Inventory Reconciliation','Inventory Reconcilation'),
]],['Project name is Inventory Reconcilation'])['fields']['title'] === 'Inventory Reconciliation',
    'Allow a small model-suggested spelling correction beyond the terminology table.');
foreach ([
    'extracurricular'=>[$field('organization','Robotics Club','Robotics Club'),$field('role','event assitant','event assitant')],
    'achievements'=>[$field('items','Received the Dean’s List award.','Dean’s List')],
    'certifications'=>[$field('items','Microsoft Office Specialist: Excel.','Microsoft Office Specialist: Excel')],
    'additional'=>[$field('title','project managment coursework','project managment coursework'),$field('items','Completed a project planning exercise.','project planning exercise')],
    'references'=>[$field('name','Fixture Mentor','Fixture Mentor'),$field('position','software dev','software dev')],
    'summary'=>[$field('summary','IT student who built a dashboard for the inventory team.','IT student who built a dashboard for the inventory team')],
    'letter'=>[$field('body','I built a stock dashboard and trained 12 colleagues to use it.','built a stock dashboard') + ['related_quotes'=>['trained 12 colleagues']]],
] as $section => $fields) {
    $evidence = array_column($fields,'quote');
    if ($section === 'letter') $evidence[] = 'trained 12 colleagues';
    $draft = MochiAgent::proposal(['section'=>$section,'fields'=>$fields],$evidence);
    $check($draft['section'] === $section && $draft['fields'] !== [],"Polish supported writing for $section.");
}
$wrongDateModel = new OpenAIService('fixture-key','gpt-6-luna',static function (array $payload) use ($check, $wrongDates): array {
    $context = json_decode($payload['input'],true,flags:JSON_THROW_ON_ERROR);
    $check(isset($context['today_in_malaysia'], $context['candidate_periods'][0]['status']), 'Every drafting path gets computed period context.');
    $result = ['scope'=>'resume','kind'=>'question','section'=>'experience','reply'=>$wrongDates,'fields'=>[],
        'mood'=>'curious','suggestion'=>'','paragraphs'=>[],'evidence'=>[],'proposals'=>[]];
    return ['status'=>200,'body'=>json_encode(['status'=>'completed','output'=>[[
        'type'=>'message','content'=>[['type'=>'output_text','text'=>json_encode($result,JSON_THROW_ON_ERROR)]],
    ]]],JSON_THROW_ON_ERROR)];
});
$agent = new MochiAgent($wrongDateModel);
$wrongDateDraft = $agent->respond(array_replace($input,['message'=>$zusWork]),[],1);
$check($wrongDateDraft['kind'] === 'proposal' && $wrongDateDraft['agentDraft']['fields']['endDate'] === '2026-10'
    && !str_contains($wrongDateDraft['reply'],'akan datang'),'A wrong model date question cannot replace a complete experience draft.');
$dateOnly = $agent->respond(array_replace($input,['message'=>'hari ni tarikh berapa?']),[],1);
$check(str_contains($dateOnly['reply'],(new DateTimeImmutable('now',new DateTimeZone('Asia/Kuala_Lumpur')))->format('d/m/Y')),'Direct date questions use the workspace clock.');
$coach = new MochiCoach($wrongDateModel);
$testClock = new DateTimeImmutable('now', new DateTimeZone('Asia/Kuala_Lumpur'));
$pastRange = $testClock->modify('first day of -3 months')->format('m/Y') . '–' . $testClock->modify('first day of -2 months')->format('m/Y');
$legacy = MochiCoach::chatInput(['message'=>'Help me write this experience for '.$pastRange.'.','screen'=>'builder','section'=>'experience']);
$check(!str_contains($coach->chat($legacy,[] ,1)['reply'],'akan datang'),'Field coaching also blocks a contradictory date reply.');
$draftFields = MochiCoach::chatInput(['intent'=>'draftFields','message'=>'Experience from '.$pastRange,'screen'=>'builder',
    'section'=>'experience','draftFields'=>[['field'=>'experience','entry'=>1,'text'=>'Served coffee.']]]);
$check(!str_contains($coach->chat($draftFields,[],1)['reply'],'akan datang'),'Bulk field drafts also block a contradictory date reply.');
$longHistory = array_fill(0, 25, ['role'=>'user','text'=>'A prior message.']);
$longHistory[24]['text'] = 'My latest message.';
$crossPage = MochiCoach::chatInput(['intent'=>'agent','screen'=>'store','message'=>'Make it shorter.','history'=>$longHistory,'letterId'=>32]);
$check(count($crossPage['history']) === 24 && end($crossPage['history'])['text'] === 'My latest message.'
    && $crossPage['agentLetterId'] === 32,'Keep bounded recent agent turns and the selected letter outside its Studio.');
$check(MochiCoach::chatInput(['intent'=>'agent','screen'=>'store','message'=>'Make it shorter.','lastPassage'=>'<other>']) === null,
    'Reject invalid identifiers at the boundary.');
$targetResume = ['id'=>1,'resume_data'=>[
    'experience'=>array_map(static fn(int $i): array => [
        'jobTitle'=>'Teaching assistant ' . $i,'company'=>'Fixture School','bullets'=>['Supported lessons.', 'Contact arif@example.com.'],
    ], range(1,25)),
    'additional'=>[['kind'=>'teaching','title'=>'Teaching Experience','items'=>['Helped pupils practise fractions.']]],
]];
$candidates = MochiSavedContext::passages(['resume'=>$targetResume], array_replace($crossPage,['message'=>'Polish the fractions point in my teaching experience.']));
$check(reset($candidates)['text'] === 'Helped pupils practise fractions.' && count($candidates) <= 20
    && !str_contains(json_encode($candidates, JSON_THROW_ON_ERROR),'example.com'),'Retrieve the named point ahead of unrelated entries and omit private text.');
$malayCandidates = MochiSavedContext::passages(['resume'=>$targetResume], array_replace($crossPage,[
    'message'=>'Tolong kemaskan butiran pecahan dalam pengalaman mengajar saya.',
]));
$check(reset($malayCandidates)['text'] === 'Helped pupils practise fractions.','Retrieve English saved wording from a Malay request.');
$solModel = new OpenAIService('fixture-key','gpt-6.2-sol',static function (array $payload) use ($check): array {
    $check($payload['model'] === 'gpt-6.2-sol' && $payload['reasoning']['effort'] === 'low' && $payload['store'] === false,
        'The isolated Sol override sends a reasoning effort the model accepts, with response storage disabled.');
    $reply = json_encode(['reply'=>'Which point would you like to revise?','kind'=>'question','section'=>'','fields'=>[],'revision_id'=>''], JSON_THROW_ON_ERROR);
    return ['status'=>200,'body'=>json_encode(['status'=>'completed','output'=>[['type'=>'message','content'=>[
        ['type'=>'output_text','text'=>$reply],
    ]]]], JSON_THROW_ON_ERROR)];
});
$check((new MochiCoach($model,$solModel))->chat($crossPage,[],1)['kind'] === 'question','Use the separate agent model for natural-language chat.');
foreach ([
    'Mochi, boleh x kau improve summary aku?'=>'summary',
    'Mochi, resume aku okay x, cun x?'=>'review',
    'Mochi, aku pernah kerja dekat 99 Speedmart'=>'experience',
    'I have created one project during my internship, the project called ABD System'=>'projects',
    'Improve my skills'=>'skills','Tolong isi kelulusan saya'=>'education',
    'Kemaskan aktiviti saya'=>'extracurricular','Tulis anugerah saya'=>'achievements','Baiki sijil saya'=>'certifications',
    'Open More sections'=>'additional','Semak rujukan'=>'references','Buka butiran peribadi'=>'personal',
    'Polish my cover letter'=>'letter',
] as $message=>$section) {
    $check(MochiWorkspaceIntent::requested($message) === $section, 'Detect the intended section from ' . $message);
}
$check(MochiWorkspaceIntent::requested('Can you improve my teaching experience?') === null, 'Do not guess between plausible teaching sections.');
$check(MochiDraftTerms::label('company','99 speed mart') === '99 Speedmart'
    && !MochiDraftTerms::supportsLabel('company','99 Speed Mart Retail Holdings Berhad','99 Speedmart'),
    'Normalize the brand spelling without claiming the legal employer.');
$check(MochiDraftTerms::publicTerm('Check public spelling of 99 Speedmart') === '99 Speedmart'
    && MochiDraftTerms::publicTerm('Check public spelling of private@example.com') === null
    && MochiDraftTerms::publicTerm('Check public spelling of my home address') === null,'Only accept a short, explicitly public lookup term.');
$lookupModel = new OpenAIService('fixture-key','gpt-6-luna',static function (array $payload) use ($check): array {
    $check($payload['input'] === '99 Speedmart' && $payload['max_tool_calls'] === 1 && $payload['store'] === false,
        'The lookup receives only the public term and has a single bounded web search call.');
    return ['status'=>200,'body'=>json_encode(['status'=>'completed','output'=>[['type'=>'message','content'=>[
        ['type'=>'output_text','text'=>'The public name is 99 Speedmart.','annotations'=>[
            ['type'=>'url_citation','url'=>'https://99speedmart.com.my/about-us/','title'=>'Company website'],
            ['type'=>'url_citation','url'=>'javascript:alert(1)','title'=>'Invalid source'],
        ]],
    ]]]],JSON_THROW_ON_ERROR)];
});
$lookup = MochiCoach::chatInput(['intent'=>'agent','message'=>'Check public spelling of 99 Speedmart','history'=>[
    ['role'=>'user','text'=>'Private candidate material from an earlier turn.'],
]]);
$lookupReply = (new MochiCoach($lookupModel))->chat($lookup,[],1);
$check(count($lookupReply['sources'])===1 && $lookupReply['sources'][0]['href']==='https://99speedmart.com.my/about-us/',
    'Return clickable HTTPS sources for public terms only.');
$evaluation = json_decode(file_get_contents(__DIR__.'/fixtures/mochi-agent-evaluations.json'), true, flags: JSON_THROW_ON_ERROR);
$evaluationClock = new DateTimeImmutable($evaluation['clock']);
foreach ($evaluation['dates'] as $case) {
    $range = MochiCareerDates::periods($case['text'], $evaluationClock)[0] ?? null;
    $actual = $range ? [$range['startDate'],$range['endDate']] : null;
    $check($actual === $case['expected'], 'Month-level normalization failed for fixture: '.$case['text']);
}
$check(!MochiCareerDates::supports('startDate','2026-05',$evaluation['dates'][1]['text']),
    'Shared-year evidence must not validate swapped start and end months.');
$check(MochiCareerDates::single('mula Mac tahun lepas', $evaluationClock) === '2025-03'
    && MochiCareerDates::single('mula Mac 2025 atau 2026', $evaluationClock) === null,
    'Resolve a relative year using the Malaysia clock and reject an ambiguous year.');
$splitDate = ['section'=>'experience','fields'=>[
    $field('jobTitle','Installer','Installer'),
    $field('company','Contoh Works','Contoh Works'),
    $field('startDate','2026-03','Mula Mac') + ['related_quotes'=>['tahun 2026']],
    $field('endDate','2026-05','Tamat Mei') + ['related_quotes'=>['tahun 2026']],
]];
$splitEvidence = ['Installer di Contoh Works','Mula Mac','Tamat Mei','tahun 2026'];
$check(MochiAgent::proposal($splitDate,$splitEvidence)['fields']['startDate'] === '2026-03'
    && MochiAgent::proposal($splitDate,array_slice($splitEvidence,0,3)) === null,
    'Accept a grounded year supplied in a different turn and reject the same guess without that evidence.');
$cashierTurns = $evaluation['scenarios'][0]['turns'];
$cashierTransport = static function (array $payload) use ($cashierTurns, $field): array {
    $message = json_decode($payload['input'], true, flags: JSON_THROW_ON_ERROR)['message'];
    $result = [
        'reply'=>'Bulan apakah kerja ini bermula dan tamat?', 'kind'=>'question','section'=>'experience',
        'clarification_fields'=>['startDate','endDate'],'task_mode'=>'continue','revision_id'=>'','education_entries'=>[],
        'fields'=>$message === $cashierTurns[0] ? [
            $field('company','99 Speedmart','99 speedmart'),
            $field('jobTitle','Cashier','cashier'),
            $field('employmentType','Part-time','part time cashier'),
            $field('location','Batu Berendam','batu berendam'),
        ] : [],
    ];
    return ['status'=>200,'body'=>json_encode(['output_text'=>json_encode($result)])];
};
$cashierModel = new MochiCoach(new OpenAIService('fixture-key',MochiCoach::DEFAULT_MODEL,$cashierTransport));
$cashierTask = [];
foreach ($cashierTurns as $index => $message) {
    $input = MochiCoach::chatInput(['message'=>$message,'intent'=>'agent','screen'=>'builder','section'=>'experience','language'=>'ms','resumeId'=>21]);
    $reply = $cashierModel->chat($input + ['task'=>$cashierTask], ['language'=>'ms'], 1);
    $check(($reply['kind'] ?? null) === 'proposal' && ($reply['agentDraft']['fields']['jobTitle'] ?? null) === 'Cashier',
        'Ready fields override a redundant model clarification and survive trimming prior messages.');
    $check($reply['agentDraft']['fields']['startDate'] === ($index < 2 ? '2026-03' : '2026-04')
        && $reply['agentDraft']['fields']['endDate'] === '2026-05'
        && $reply['agentDraft']['fields']['location'] === 'Batu Berendam'
        && $reply['agentDraft']['fields']['employmentType'] === 'Part-time',
        'An explicit correction changes only the intended month and retains the accepted year and work facts.');
    $cashierTask = $reply['agentTask'];
}

$toolRequests = 0;
$toolTransport = static function(array $payload) use (&$toolRequests,$check): array {
    $toolRequests++;
    $check($payload['store'] === false && !isset($payload['previous_response_id']), 'Function calling keeps provider storage disabled.');
    if ($toolRequests === 1) {
        $check(in_array('get_product_help',array_column($payload['tools'],'name'),true), 'Expose typed native function definitions.');
        return ['status'=>200,'body'=>json_encode(['output'=>[[
            'type'=>'function_call','call_id'=>'call_fixture','name'=>'get_product_help','arguments'=>'{"page":"studio"}',
        ]]])];
    }
    $last = end($payload['input']);
    $check($last['type'] === 'function_call_output' && $last['call_id'] === 'call_fixture'
        && json_decode($last['output'],true)['href'] === '/builder', 'Feed a validated tool result back to the matching call ID.');
    return ['status'=>200,'body'=>json_encode(['output_text'=>json_encode(['reply'=>'Open Preview before downloading.',
        'kind'=>'advice','section'=>'','fields'=>[],'task_mode'=>'none','clarification_fields'=>[]])])];
};
$toolsCoach = new MochiCoach(new OpenAIService('fixture-key',MochiCoach::DEFAULT_MODEL,$toolTransport));
$toolsReply = $toolsCoach->chat(MochiCoach::chatInput(['intent'=>'agent','message'=>'How does exporting work?']),[],1);
$check($toolRequests === 2 && $toolsReply['kind'] === 'advice', 'End a native tool turn with a checked final reply.');
$duplicateRounds = 0;
$duplicateTransport = static function(array $payload) use (&$duplicateRounds,$check): array {
    $duplicateRounds++;
    if ($duplicateRounds < 3) {
        return ['status'=>200,'body'=>json_encode(['output'=>[[
            'type'=>'function_call','call_id'=>'call_duplicate_'.$duplicateRounds,'name'=>'get_product_help',
            'arguments'=>'{"page":"studio"}',
        ]]])];
    }
    $last = end($payload['input']);
    $check($payload['tool_choice'] === 'none' && json_decode($last['output'],true)['reason'] === 'duplicate_tool_call',
        'Prevent repeated identical actions and force a terminal response.');
    return ['status'=>200,'body'=>json_encode(['output_text'=>json_encode([
        'reply'=>'Open Preview before downloading.', 'kind'=>'advice','section'=>'','fields'=>[],
    ])])];
};
$duplicateCoach = new MochiCoach(new OpenAIService('fixture-key',MochiCoach::DEFAULT_MODEL,$duplicateTransport));
$duplicateCoach->chat(MochiCoach::chatInput(['intent'=>'agent','message'=>'How does exporting work?']),[],1);
$check($duplicateRounds === 3, 'Keep the native tool loop bounded.');

// Candidate phrasing from the product brief: mixed Malay-English, any order, informal duties.
$speedmart = 'Saya pernah kerja dekat 99 speedmart, start bulan 3 resign bulan 6, 2026, as cashier, aku kerja jaga sales, inventory and susun stock.';
$loose = MochiResumeIntake::experience($speedmart, []);
$check(MochiWorkspaceIntent::requested($speedmart) === 'experience'
    && ($loose['fields']['jobTitle'] ?? null) === 'Cashier' && ($loose['fields']['company'] ?? null) === '99 Speedmart'
    && ($loose['fields']['startDate'] ?? null) === '2026-03' && ($loose['fields']['endDate'] ?? null) === '2026-06',
    'Read role, employer and a resign month in any order from mixed Malay-English.');
$check(($loose['fields']['bullets'] ?? '') === "Handled customer sales transactions and payments\nMonitored and tracked inventory levels\nArranged and organised stock on shelves"
    && ($loose['evidence']['bullets'] ?? '') === 'jaga sales, inventory and susun stock',
    'Rewrite informal duties as resume bullets and keep the candidate wording as evidence.');
$check(MochiResumeIntake::dutyBullets('jaga sales and fix the aircond') === null,
    'Leave unfamiliar duties to the writing model instead of guessing.');
$skillsSentence = 'I have two skills, pernah kerja buat VB6 and ade problem solving skills.';
$skillDraft = MochiResumeIntake::skills($skillsSentence, []);
$check(MochiWorkspaceIntent::requested($skillsSentence) === 'skills'
    && ($skillDraft['fields'] ?? null) === ['interpersonal'=>'Problem-Solving','technical'=>'Visual Basic 6'],
    'Recognise VB6 and problem solving inside a sentence and use standard resume names.');
$check(MochiResumeIntake::skills('I have skills in VB6 and Kotlin', []) === null
    && (MochiResumeIntake::mentionedSkills('I have skills in VB6 and Kotlin')['complete'] ?? true) === false,
    'Hand an unknown skill to the model rather than silently dropping it.');
$skillsReview = new ReflectionMethod(MochiDocumentActions::class, 'newSkills');
[$freshSkills, $savedSkills] = $skillsReview->invoke(null, ['interpersonal'=>'Problem-Solving, Teamwork'], $skillDraft['fields']);
$check($freshSkills === ['technical'=>'Visual Basic 6'] && $savedSkills === ['Problem-Solving']
    && MochiDocumentActions::skillsReply(['fields'=>$freshSkills,'alreadyPresent'=>$savedSkills], 'en')
        === 'I can see Problem-Solving is already in your Skills, so I only prepared Visual Basic 6 for you to review.'
    && str_contains((string) MochiDocumentActions::skillsReply(['fields'=>$skillDraft['fields'],'alreadyPresent'=>['Problem-Solving','Visual Basic 6'],'reason'=>'duplicate'], 'ms'), 'Tiada yang baharu'),
    'Tell the candidate which skills are already saved and propose only the new ones.');

if (in_array('--unit', $argv, true)) {
    fwrite(STDOUT, "Mochi agent passed $checks validation checks.\n");
    exit;
}

$fixture = new StoreHttpFixture($root, true);
try {
    $seed = $fixture->start();
    $dsn = 'mysql:host=' . Config::get('db.host') . ';port=' . Config::get('db.port') . ';dbname=' . $seed['database'];
    $db = new PDO($dsn,Config::get('db.user'),Config::get('db.password'),[PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC]);
    $admin = (int)$db->query('SELECT MIN(id) FROM admins')->fetchColumn();
    $id = (new TokenStore($db))->savePackage(null,[
        'name'=>'Mochi agent fixture','active'=>true,'highlighted'=>false,'currency'=>'MYR','priceMinor'=>100,
        'tokens'=>0,'bonusTokens'=>0,'sortOrder'=>0,'features'=>['mochi_coach'=>null,'templates'=>null],
    ],$admin);
    $version = (int)$db->query('SELECT version FROM token_packages WHERE id=' . $id)->fetchColumn();
    (new PackageAccess($db))->grant($id,['userId'=>$seed['userId'],'version'=>$version,'reference'=>'mochi-agent-check-0001','reason'=>'Fixture','includeTokens'=>false],$admin);
    $resume = new ResumeRepository($db);
    $letters = new CoverLetterRepository($db);
    $letterId = $letters->save(null,$seed['userId'],$seed['resumeId'],['company'=>'Fixture Company','role'=>'Operations Intern','body'=>'Current draft.']);
    $csrf = '';
    $call = static function (string $path, ?array $data = null, string $account = 'candidate', bool $withCsrf = true, string $method = 'POST') use ($fixture, &$csrf): array {
        $curl = curl_init($fixture->base . $path);
        $headers = ['Accept: application/json','X-Document-Generation: 0'];
        $options = [CURLOPT_RETURNTRANSFER=>true,CURLOPT_TIMEOUT=>15];
        if ($account !== '') {
            $jar = $fixture->directory . '/' . $account . '.cookies';
            $options += [CURLOPT_COOKIEFILE=>$jar,CURLOPT_COOKIEJAR=>$jar];
        }
        if ($data !== null) {
            $options += [CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_POSTFIELDS=>json_encode($data,JSON_THROW_ON_ERROR)];
            $headers[] = 'Content-Type: application/json';
            if ($withCsrf) $headers[] = 'X-CSRF-Token: ' . $csrf;
        }
        curl_setopt_array($curl,$options + [CURLOPT_HTTPHEADER=>$headers]);
        $raw = curl_exec($curl);
        $status = (int)curl_getinfo($curl,CURLINFO_RESPONSE_CODE);
        curl_close($curl);
        return [$status,json_decode((string)$raw,true) ?? []];
    };
    $request = static fn(string $message, array $extra=[]): array => $extra + ['intent'=>'agent','message'=>$message,'screen'=>'profile'];
    $apply = '/api/mochi/apply';
    $chat = '/api/mochi/chat';
    $check($call($apply,['proposal'=>'random'],'')[0] === 401,'Saving requires a candidate session.');
    $check($call('/api/auth/login',['email'=>'amina@qa.regen.local','password'=>'New-Password-567890'])[0] === 200,'Sign in to the disposable fixture.');
    $candidateStatus = $call('/api/mochi/status')[1];
    $csrf = $candidateStatus['csrfToken'];
    $check($call($apply,['proposal'=>'random'],'candidate',false)[0] === 403,'The save requires a valid CSRF token.');
    $check($call($apply,['proposal'=>base64_encode(str_repeat('x',60))])[0] === 422,'Reject an unissued token.');
    $question = $call($chat,$request('summary ni kena tulis apa?'))[1];
    $check($question['kind'] === 'question' && !isset($question['proposal']),'A coaching question cannot write to a resume.');
    $output = $call($chat,$request('I built an inventory dashboard',['history'=>[
        ['role'=>'user','text'=>'summary ni kena tulis apa?'],
        ['role'=>'assistant','text'=>'What role are you targeting?'],
    ]]))[1];
    $summary = $output['proposal'] ?? [];
    $check(isset($summary['token']) && $summary['section'] === 'summary','A short answer outside the editor can generate a targeted proposal.');
    $resume->saveSection($seed['resumeId'],$seed['userId'],'summary','Updated after review opened.');
    $check($call($apply,['proposal'=>$summary['token']])[0] === 409,'A newer edit wins over an older proposal.');
    $check($resume->getPrimaryByUser($seed['userId'])['resume_data']['summary'] === 'Updated after review opened.','Conflict preserves the newer candidate text.');
    $work = $call($chat,$request('I worked at Fixture Semiconductor Sdn Bhd in Melaka, Malaysia, as a Web Developer Intern from March 2026 to Ogos 2026.'))[1]['proposal'];
    $check($work['section'] === 'experience' && $work['confirmation'] === 'company','Detect experience from ordinary chat and request employer confirmation.');
    $check($call($apply,['proposal'=>$work['token']])[0] === 422,'An unchecked employer cannot be saved.');
    $before = count($resume->getPrimaryByUser($seed['userId'])['resume_data']['experience']);
    $approval = ['proposal'=>$work['token'],'confirmed'=>true];
    $check($call($apply,$approval)[0] === 200 && $call($apply,$approval)[0] === 200,'A retry after success is idempotent.');
    $stored = $resume->getPrimaryByUser($seed['userId'])['resume_data']['experience'];
    $check(count($stored) === $before+1 && end($stored)['startDate'] === '2026-03' && end($stored)['company'] === 'Fixture Semiconductor Sdn Bhd','One approval adds one canonical entry.');
    $draft = $call($chat,$request('Help me with the Operations Intern cover letter. I wrote stock reports.'))[1]['proposal'];
    $check($draft['documentId'] === $letterId && $draft['mode'] === 'replace' && $draft['previous'] === 'Current draft.','A single saved letter can be reviewed from another page.');
    $check($call($apply,['proposal'=>$draft['token']])[0] === 200
        && str_contains($letters->get($letterId,$seed['userId'])['body'],'I wrote stock reports'),'Save the approved letter body.');
    $check($call($chat,$request('agent provider busy'))[1]['reason'] === 'busy','Preserve the existing provider retry state.');
    $teaching = ['kind'=>'teaching','title'=>'Teaching Experience','items'=>[
        'Helped pupils practise fractions.', 'Prepared worksheets for maths practice.', 'Contact arif@example.com.',
    ]];
    $resume->saveSection($seed['resumeId'],$seed['userId'],'experience',[...$stored,[
        'jobTitle'=>'Teaching Assistant','company'=>'Fixture School','startDate'=>'2024-01','endDate'=>'2024-05',
        'bullets'=>['Supported weekly reading lessons.'],
    ]]);
    $resume->saveSection($seed['resumeId'],$seed['userId'],'additional',[$teaching]);
    $teachingPrompt = 'Can you improve my teaching experience?';
    $clarification = $call($chat,$request($teachingPrompt))[1];
    $check($clarification['kind'] === 'question' && str_contains($clarification['reply'],'paste the point'),
        'An unshared saved point is unavailable to the model.');
    $clarification = $call($chat,$request($teachingPrompt,['useSavedResume'=>true,'screen'=>'dashboard']))[1];
    $check($clarification['kind'] === 'question' && str_contains($clarification['reply'],'Teaching Assistant'),
        'Disambiguate two plausible teaching destinations before drafting.');
    $revisionRequest = $request('The first point under Teaching Experience, please.',[
        'screen'=>'store','useSavedResume'=>true,'history'=>[
            ['role'=>'user','text'=>$teachingPrompt],['role'=>'assistant','text'=>$clarification['reply']],
        ],
    ]);
    $revision = $call($chat,$revisionRequest)[1]['proposal'];
    $check($revision['mode'] === 'replace' && $revision['confirmation'] === '' && str_contains($revision['entryLabel'],'Teaching Experience')
        && $revision['previous'] === $teaching['items'][0] && !isset($revision['revision']), 'Review only the identified point with its current wording.');
    $edited = $teaching;
    $edited['items'][1] = 'Updated another point while the proposal was open.';
    $resume->saveSection($seed['resumeId'],$seed['userId'],'additional',[$edited]);
    $check($call($apply,['proposal'=>$revision['token']])[0] === 409,'A concurrent edit makes a specific passage proposal stale.');
    $revision = $call($chat,$revisionRequest)[1]['proposal'];
    $check($call($apply,['proposal'=>$revision['token']])[0] === 200 && $call($apply,['proposal'=>$revision['token']])[0] === 200,
        'A specific replacement can be applied once and safely retried.');
    $edited['items'][0] = 'Helped pupils practise working with fractions.';
    $check($resume->getById($seed['resumeId'],$seed['userId'])['resume_data']['additional'] == [$edited],
        'A replacement preserves all other points, including text excluded from the model.');
    $invalid = $call($chat,$request('agent uses a wrong passage',['useSavedResume'=>true]))[1];
    $check($invalid['kind'] === 'question' && !isset($invalid['proposal']),'Reject a mismatched model revision identifier.');
    $resume->saveSection($seed['resumeId'],$seed['userId'],'additional',[$teaching]);
    $key = random_bytes(32);
    $iv = random_bytes(12);
    $purpose = (new ReflectionClass(MochiDocumentActions::class))->getConstant('INTENT');
    $payload = json_encode(['user'=>$seed['userId'], 'exp'=>time()-1], JSON_THROW_ON_ERROR);
    $expired = openssl_encrypt($payload,'aes-256-gcm',$key,OPENSSL_RAW_DATA,$iv,$tag,$purpose);
    $check((new MochiDocumentActions($db,$resume))->apply($seed['userId'],['proposal'=>base64_encode($iv.$tag.$expired)],$key)['reason'] === 'expired',
        'An expired proposal is refused before touching the document.');
    $check($call('/api/auth/login',['email'=>'other@qa.regen.local','password'=>'Qa-Other-567890'],'other')[0] === 200,'Sign in as the separate fixture candidate.');
    $csrf = $call('/api/mochi/status',account:'other')[1]['csrfToken'];
    $check($call($apply,$approval,'other')[0] === 403,'A candidate without Mochi cannot use the apply route.');
    $otherId = (int)$db->query("SELECT id FROM users WHERE email='other@qa.regen.local'")->fetchColumn();
    (new PackageAccess($db))->grant($id,['userId'=>$otherId,'version'=>$version,'reference'=>'mochi-agent-check-0002','reason'=>'Fixture','includeTokens'=>false],$admin);
    $check($call('/api/mochi/status',account:'other')[1]['chatScope'] !== $candidateStatus['chatScope'],
        'Chat contents are restored only within the current candidate session.');
    $check($call($apply,$approval,'other')[0] === 422,'A proposal from another authenticated session cannot be used.');
    $empty = $call($chat,$request('I worked at Fixture Semiconductor Sdn Bhd in Melaka, Malaysia, as a Web Developer Intern from March 2026 to Ogos 2026.'),'other')[1]['proposal'];
    $check($empty['reason'] === 'no_resume' && !isset($empty['token']),'A candidate without a resume gets a template link and a draft preview.');
    $other = (new UserRepository($db))->findById($otherId);
    $otherResumeId = (int)$resume->getOrCreatePrimary($otherId,$other,'Mochi intake fixture')['id'];
    $rojakDraft = $call($chat,$request($rojakWork),'other')[1]['proposal'];
    $check($rojakDraft['fields']['startDate'] === '2026-09' && $rojakDraft['fields']['endDate'] === '2026-10'
        && $rojakDraft['fields']['jobTitle'] === 'Barista' && $rojakDraft['fields']['company'] === 'Cedar Coffee'
        && $rojakDraft['fields']['location'] === 'Batu Berendam' && $rojakDraft['fields']['employmentType'] === 'Part-time'
        && str_contains($rojakDraft['fields']['bullets'],'adjusted orders to customer requests'),
        'Review the first work message with the branch, exact months, and grounded English duties.');
    $check($call($apply,['proposal'=>$rojakDraft['token'],'confirmed'=>true],'other')[0] === 200
        && $resume->getById($otherResumeId,$otherId)['resume_data']['experience'][0]['endDate'] === '2026-10','Save the rojak work entry to the correct resume.');
    $skillsDraft = $call($chat,$request($rojakSkills),'other')[1]['proposal'];
    $check($skillsDraft['fields'] === $skillFields,'Show the skills proposal immediately.');
    $followUpDraft = $call($chat,$request('yes',['history'=>[
        ['role'=>'user','text'=>$rojakSkills],
        ['role'=>'assistant','text'=>'How did you learn those skills?'],
        ['role'=>'user','text'=>'belajar'],
        ['role'=>'assistant','text'=>'VS Code di bawah software?'],
    ]]),'other')[1]['proposal'];
    $check($followUpDraft['fields'] === $skillFields && $call($apply,['proposal'=>$followUpDraft['token']],'other')[0] === 200
        && $resume->getById($otherResumeId,$otherId)['resume_data']['skills']['software'] === 'VS Code',
        'A short follow-up keeps the original skills and saves them to their groups.');
    $csrf = $candidateStatus['csrfToken'];
    $beforeDaily = $call('/api/mochi/status')[1]['daily'];
    $check($beforeDaily['remaining'] === $beforeDaily['limit'] - $beforeDaily['used'] && str_ends_with($beforeDaily['resetsAt'],'T00:00:00+08:00'),
        'Show the real remaining requests and Malaysia midnight reset.');
    $review = $call($chat,$request('Mochi, resume aku okay x, cun x?',['screen'=>'store','language'=>'ms']))[1];
    $check($review['kind']==='advice' && str_contains($review['reply'],'resume tersimpan')
        && $review['navigation']['href']==='/builder?id='.$seed['resumeId'].'&review=1'
        && $review['daily']['used']===$beforeDaily['used'],'A local review leads to the correct resume without using a model request.');
    $workIntake = $call($chat,$request('Mochi, aku pernah kerja dekat 99 Speedmart',['screen'=>'dashboard','language'=>'ms']))[1];
    $check($workIntake['navigation']['section']==='experience' && str_contains($workIntake['reply'],'jawatan')
        && $workIntake['sources'][0]['href']==='https://99speedmart.com.my/about-us/','Recognize a Malaysian employer and ask for the role in Experience.');
    $projectIntake = $call($chat,$request('I have created one project during my internship, the project called ABD System',['screen'=>'store']))[1];
    $check($projectIntake['navigation']['section']==='projects' && str_contains($projectIntake['reply'],'ABD System')
        && !isset($projectIntake['proposal']),'A named internship project enters Projects without asking its title again.');
    $check(isset($call($chat,$request('Check public spelling of 99 Speedmart'))[1]['reply'])
        && (new MochiPolicy($db))->usedToday($seed['userId'])===$beforeDaily['used'],'A disabled public lookup makes no provider request.');
    $policy = new MochiPolicy($db);
    $policy->saveAccount($seed['userId'],['mode'=>'inherit','dailyTokens'=>$beforeDaily['used']],$admin);
    $db->exec("DELETE FROM app_rate_limits WHERE bucket_name='mochi-chat-minute'");
    $limited = $call($chat,$request('Rewrite my summary',['screen'=>'store']))[1];
    $check($limited['reason']==='daily' && $limited['daily']['remaining']===0 && $limited['navigation']['section']==='summary',
        'Report the exhausted allowance and still identify the user’s intended section.');
    $check($call($chat,$request('Mochi, resume aku okay x, cun x?'))[1]['kind']==='advice','Local review works at the exhausted AI limit.');
    $policy->saveAccount($seed['userId'],['mode'=>'inherit','dailyTokens'=>null],$admin);
    $resume->saveSection($seed['resumeId'],$seed['userId'],'education',$savedEducation);
    $db->exec("DELETE FROM app_rate_limits WHERE bucket_name IN ('mochi-chat-minute','mochi-apply-minute')");
    $memoryPath = '/api/mochi/conversation';
    $check($call($memoryPath,['enabled'=>true],withCsrf:false,method:'PUT')[0] === 403,'Account retention requires CSRF.');
    $saved = $call($memoryPath,['enabled'=>true],method:'PUT')[1]['conversation'];
    $check($saved['turns'] === [] && $saved['revision'] === 0, 'Opt in before storing new agent turns.');
    $sendSaved = static fn(string $message, array $saved, array $extra = []): array => $request($message,$extra + [
        'conversationId'=>$saved['id'],'conversationRevision'=>$saved['revision'],'requestId'=>bin2hex(random_bytes(16)),
        'resumeId'=>$seed['resumeId'],
    ]);
    $firstRequest = $sendSaved($cashierTurns[0],$saved,['screen'=>'builder','section'=>'experience']);
    $first = $call($chat,$firstRequest)[1];
    $check($first['proposal']['fields']['startDate'] === '2026-03' && $first['proposal']['fields']['endDate'] === '2026-05'
        && $first['proposal']['suggestions'] === ['Processed customer purchases at the checkout.'],
        'Prepare all known cashier fields with suggestions outside confirmed facts.');
    $charges = $policy->usedToday($seed['userId']);
    $check($call($chat,$firstRequest)[1]['proposal']['token'] === $first['proposal']['token']
        && $policy->usedToday($seed['userId']) === $charges, 'Replay a completed logical turn without taking another daily request.');
    $check($call($chat,array_replace($firstRequest,['message'=>'Different words']))[0] === 409,
        'A logical ID cannot be reused with a changed payload.');
    $second = $call($chat,$sendSaved($cashierTurns[1],$first['conversation']))[1];
    $check($call($chat,$sendSaved('This would conflict.', $first['conversation']))[0] === 409,
        'A stale tab cannot append to a newer conversation revision.');
    $afterRefresh = $call('/api/mochi/status')[1]['conversation'];
    $check(count($afterRefresh['turns']) === 4 && $afterRefresh['lastReply']['proposal']['fields']['endDate'] === '2026-05',
        'Recover the completed draft and turns without sending browser history.');
    $third = $call($chat,$sendSaved($cashierTurns[2],$afterRefresh))[1];
    $check($third['proposal']['fields']['startDate'] === '2026-04' && $third['proposal']['fields']['endDate'] === '2026-05'
        && $third['proposal']['fields']['location'] === 'Batu Berendam', 'Continue and correct the same task across pages.');
    $check($call($apply,['proposal'=>$second['proposal']['token'],'confirmed'=>true])[0] === 409,
        'A newer accepted correction invalidates an earlier approval.');
    $approved = $call($apply,['proposal'=>$third['proposal']['token'],'confirmed'=>true]);
    $check($approved[0] === 200 && $approved[1]['conversation']['task']['status'] === 'completed'
        && !isset($approved[1]['conversation']['lastReply']['proposal']), 'Mark completion and remove the pending review only after explicit approval.');
    $check($call($apply,['proposal'=>$third['proposal']['token'],'confirmed'=>true])[0] === 200,
        'Replay an approved conversation proposal without adding a second entry.');
    $check($call($memoryPath,['enabled'=>false],method:'PUT')[0] === 200
        && $call('/api/mochi/status')[1]['conversation'] === null, 'Clear removes the durable conversation.');
    $changedRecord = $call($chat,$request('Change the cashier start date to February 2026.',[
        'screen'=>'builder','section'=>'experience','useSavedResume'=>true,'resumeId'=>$seed['resumeId'],
    ]))[1]['proposal'];
    $check($changedRecord['mode'] === 'replace' && $changedRecord['previousFields']['startDate'] === '2026-04'
        && $call($apply,['proposal'=>$changedRecord['token']])[0] === 200, 'Revise an authorized record in place using its revision-bound identifier.');
    $newLetter = $call($chat,$request('Buat surat baru untuk Software Engineer di Contoh Systems.'))[1];
    $check($newLetter['proposal']['mode'] === 'newLetter' && $newLetter['proposal']['fields']['company'] === 'Contoh Systems'
        && $newLetter['navigation']['href'] === '/cover-letters?new=1' && !isset($newLetter['proposal']['token']),
        'Prepare a fresh unsaved letter with known metadata even when a saved letter exists.');
    $ticketsBefore = (int)$db->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn();
    $supportDraft = $call($chat,$request('Prepare a support ticket about my PDF button not responding.'))[1]['supportDraft'] ?? null;
    $check($supportDraft['category'] === 'resume' && (int)$db->query('SELECT COUNT(*) FROM support_tickets')->fetchColumn() === $ticketsBefore,
        'A native support tool prepares the real form without submitting a ticket.');
    $educationRequest = $request($educationInput['message'],['screen'=>'builder','section'=>'education',
        'history'=>$educationHistory,'useSavedResume'=>true]);
    $educationProposal = $call($chat,$educationRequest)[1]['proposal'];
    $check($educationProposal['mode']==='updateEducationDates' && count($educationProposal['entries'])===2,
        'Review both matched qualifications in one signed proposal.');
    $concurrentEducation = $savedEducation;
    $concurrentEducation[0]['cgpa'] = 'A+';
    $resume->saveSection($seed['resumeId'],$seed['userId'],'education',$concurrentEducation);
    $check($call($apply,['proposal'=>$educationProposal['token']])[0]===409,
        'A concurrent edit protects all entries from a stale batch.');
    $educationProposal = $call($chat,$educationRequest)[1]['proposal'];
    $check($call($apply,['proposal'=>$educationProposal['token']])[0]===200
        && $call($apply,['proposal'=>$educationProposal['token']])[0]===200,'One approval saves both updates and retries safely.');
    $educationSaved = $resume->getPrimaryByUser($seed['userId'])['resume_data']['education'];
    $check(count($educationSaved)===2 && array_column($educationSaved,'endDate')===['2020-12','2024-03']
        && array_column($educationSaved,'cgpa')===['A+','3.45'],'Update the two dates without duplicating entries or changing grades.');
    $resume->saveSection($seed['resumeId'],$seed['userId'],'education',$savedEducation);
    fwrite(STDOUT, "Mochi agent passed $checks checks.\n");
    $browserMode = getenv('MOCHI_AGENT_BROWSER');
    if (in_array($browserMode,['1','intake'],true)) {
        $script = $browserMode === 'intake' ? 'check-mochi-intake-browser.cjs' : 'check-mochi-agent-browser.cjs';
        foreach ($browserMode === 'intake' ? [''] : ['en','ms'] as $language) {
            // Each browser flow starts with a fresh minute allowance in this disposable database.
            $db->exec("DELETE FROM app_rate_limits WHERE bucket_name IN ('mochi-chat-minute','mochi-apply-minute','mochi-daily','mochi-app-daily')");
            $process = proc_open(['node', __DIR__ . '/' . $script, $fixture->base, (string)$seed['resumeId'], (string)$letterId,$language],
                [1 => STDOUT,2 => STDERR], $pipes, $root);
            if (!is_resource($process) || proc_close($process) !== 0) throw new RuntimeException('Mochi browser checks failed.');
        }
    }
} finally {
    $fixture->close();
}
