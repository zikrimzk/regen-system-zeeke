<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__);require $root.'/vendor/autoload.php';require __DIR__.'/fixtures/StoreHttpFixture.php';
use ReGen\{AdminRoutes,Config,Onboarding,PackageClaims,TermsConsent,TokenStore,UserRepository};

$count=0;
$check=static function(bool $ok,string $message)use(&$count):void{$count++;if(!$ok)throw new RuntimeException($message);};

// What is held and who may administer it. With --integration, a disposable database is also created and dropped.
foreach(['/dashboard','/builder','/templates','/store','/mochi'] as $page)$check(Onboarding::holdsPage('questions',$page),'Held while answering: '.$page);
foreach(['/welcome','/profile','/support','/store/payments'] as $page)$check(!Onboarding::holdsPage('questions',$page),'Always open: '.$page);
$check(!Onboarding::holdsPage('claim','/store')&&Onboarding::holdsPage('claim','/builder'),'K-Store opens for the claim step only.');
foreach(['/api/dashboard','/api/resume/1','/api/pdf/1/preview','/api/ai/status','/api/mochi/chat'] as $api)$check(Onboarding::holdsApi($api),'Held API: '.$api);
foreach(['/api/auth/me','/api/profile','/api/onboarding','/api/store/claims','/api/mochi/status'] as $api)$check(!Onboarding::holdsApi($api),'Open API: '.$api);
$check(AdminRoutes::capabilities('/api/admin/onboarding','GET')===['onboarding.view'],'Totals need onboarding access.');
$check(AdminRoutes::capabilities('/api/admin/onboarding/responses','GET')===['onboarding.view','users.view'],'Names need user access too.');
$check(AdminRoutes::capabilities('/api/admin/onboarding/questions','POST')===['onboarding.view','onboarding.manage'],'Editing needs manage access.');
$check(AdminRoutes::requiresStepUp('/api/admin/onboarding/settings','PUT'),'Settings need a fresh code.');
if(!in_array('--integration',$argv,true)){echo "Onboarding checks passed ($count assertions; unit only, no database).
";exit(0);}
$fixture=new StoreHttpFixture($root);
$client=static function(string $jar)use($fixture):Closure{
    $csrf='';
    return static function(string $path,string $method='GET',?array $body=null,?string $token=null)use($fixture,$jar,&$csrf):array{
        $h=curl_init($fixture->base.$path);$headers=['Accept: application/json'];
        if($body!==null)$headers[]='Content-Type: application/json';
        if(($token??$csrf)!=='')$headers[]='X-CSRF-Token: '.($token??$csrf);
        $location='';
        curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$fixture->directory.'/'.$jar,CURLOPT_COOKIEJAR=>$fixture->directory.'/'.$jar,CURLOPT_TIMEOUT=>20,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers,
            CURLOPT_HEADERFUNCTION=>static function($handle,string $line)use(&$location):int{if(stripos($line,'Location:')===0)$location=trim(substr($line,9));return strlen($line);}]);
        if($body!==null)curl_setopt($h,CURLOPT_POSTFIELDS,json_encode($body===[]?new stdClass():$body));
        $raw=(string)curl_exec($h);$status=curl_getinfo($h,CURLINFO_RESPONSE_CODE);curl_setopt($h,CURLOPT_COOKIELIST,'FLUSH');unset($h);
        $json=json_decode($raw,true)??[];if(isset($json['csrfToken']))$csrf=$json['csrfToken'];
        return ['status'=>$status,'json'=>$json,'body'=>$raw,'location'=>$location];
    };
};
try{
    $f=$fixture->start();
    $db=new PDO('mysql:host='.Config::get('db.host').';port='.Config::get('db.port').';dbname='.$f['database'].';charset=utf8mb4',Config::get('db.user'),Config::get('db.password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_INIT_COMMAND=>"SET time_zone='+00:00'"]);
    $db->exec("DELETE FROM operations_settings WHERE setting_key='onboarding'");
    // The migration must be safe to run on a database that already has it, and seeds the three questions once.
    $db->exec(file_get_contents($root.'/database/migrations/044_onboarding.sql'));
    $flow=new Onboarding($db);$users=new UserRepository($db);$store=new TokenStore($db);
    $admin=(int)$db->query("SELECT id FROM admins WHERE email='jamie@qa.regen.local'")->fetchColumn();
    $questions=$flow->questions(true);
    $check(count($questions)===3&&array_column($questions,'key')===['source','career_stage','first_goal'],'Three questions are seeded once, in order.');
    [$source,$career,$goal]=array_column($questions,'id');
    $check(count($questions[0]['options'])===12&&count($questions[1]['options'])===6&&count($questions[2]['options'])===5,'Seeded answer lists match the brief.');

    $person=function(string $email)use($users,$db):int{
        $user=$users->create(['firstName'=>'Qa','lastName'=>'Person','email'=>$email,'password'=>'Qa-Person-567890']);
        $db->prepare('UPDATE users SET email_verified_at=UTC_TIMESTAMP() WHERE id=?')->execute([$user['id']]);return (int)$user['id'];
    };
    $signIn=function(string $email)use($client):Closure{$call=$client(md5($email).'.cookies');$r=$call('/api/auth/login','POST',['email'=>$email,'password'=>'Qa-Person-567890']);if($r['status']!==200)throw new RuntimeException('Sign-in failed: '.$r['body']);$call('/api/auth/me');return $call;};
    $answerAll=function(Closure $call,string $goalKey)use($source,$career,$goal):array{
        $call('/api/onboarding/answers','POST',['questionId'=>$source,'option'=>'instagram']);
        $call('/api/onboarding/answers','POST',['questionId'=>$career,'option'=>'studying']);
        return $call('/api/onboarding/answers','POST',['questionId'=>$goal,'option'=>$goalKey])['json'];
    };

    $anonymous=$client('anon.cookies');
    $check($anonymous('/api/onboarding')['status']===401,'Onboarding requires sign-in.');
    $check($anonymous('/welcome')['status']===302,'Visitors are sent to sign in.');

    // No free package exists yet.
    $first=$person('first@qa.regen.local');$call=$signIn('first@qa.regen.local');
    $r=$call('/dashboard');$check($r['status']===303&&$r['location']==='/welcome','An unfinished account is held at the welcome page.');
    foreach(['/builder','/cover-letters','/templates','/mochi','/store','/notifications'] as $page)$check($call($page)['location']==='/welcome','Product pages are held: '.$page);
    foreach(['/welcome','/profile','/support'] as $page)$check($call($page)['status']===200,'Account and help pages stay open: '.$page);
    foreach(['/api/dashboard','/api/templates','/api/cover-letters','/api/resume/1','/api/pdf/1/preview','/api/ai/status','/api/mochi/profile'] as $api){$r=$call($api);$check($r['status']===403&&($r['json']['code']??'')==='ONBOARDING_REQUIRED','Product APIs are held: '.$api);}
    $check($call('/api/dashboard','POST',['title'=>'x'])['status']===403,'Writes are held too.');
    $check($call('/api/profile')['status']===200,'The profile API stays open.');
    $check(($call('/api/mochi/status')['json']['code']??'')!=='ONBOARDING_REQUIRED','Mochi status stays readable.');
    $view=$call('/api/onboarding')['json'];
    $check($view['stage']==='terms'&&$view['termsAccepted']===false,'Terms come first when not yet accepted.');
    $check($call('/api/onboarding/answers','POST',['questionId'=>$source,'option'=>'instagram'])['status']===422,'Answers wait for the terms.');
    $check($call('/api/auth/terms','POST',['acceptTerms'=>false])['status']===400,'The terms need an explicit yes.');
    $check($call('/api/auth/terms','POST',['acceptTerms'=>true])['status']===200,'Terms accepted.');
    $check($call('/api/onboarding')['json']['stage']==='questions','Questions follow the terms.');
    $check($call('/api/onboarding/answers','POST',['questionId'=>$source,'option'=>'instagram'],'forged')['status']===403,'Answers enforce CSRF.');
    foreach([['questionId'=>$source,'option'=>'nope'],['questionId'=>(string)$source,'option'=>'instagram'],['questionId'=>$source],['questionId'=>$source,'option'=>['instagram']]] as $bad)$check($call('/api/onboarding/answers','POST',$bad)['status']===422,'Invalid answers are rejected.');
    $check($call('/api/onboarding/answers','POST',['questionId'=>999999,'option'=>'instagram'])['status']===409,'Unknown questions ask for a reload.');
    $call('/api/onboarding/answers','POST',['questionId'=>$source,'option'=>'instagram','detail'=>'ignored']);
    $call('/api/onboarding/answers','POST',['questionId'=>$career,'option'=>'other','detail'=>'<b>Gap year</b> '.str_repeat('x',400),'userId'=>999]);
    $details=$db->query('SELECT question_id,detail FROM user_onboarding_answers WHERE user_id='.$first)->fetchAll(PDO::FETCH_KEY_PAIR);
    $check($details[$source]===''&&str_starts_with($details[$career],'<b>Gap year</b>')&&mb_strlen($details[$career])<=Onboarding::DETAIL_MAX,'Notes are kept only where offered, stored as plain text and capped.');
    $check($call('/dashboard')['location']==='/welcome','Part-finished accounts stay held.');
    $call('/api/onboarding/answers','POST',['questionId'=>$source,'option'=>'google']);
    $check((int)$db->query('SELECT COUNT(*) FROM user_onboarding_answers WHERE user_id='.$first)->fetchColumn()===2,'Changing an answer replaces it.');
    $done=$call('/api/onboarding/answers','POST',['questionId'=>$goal,'option'=>'cover_letter'])['json'];
    $check($done['stage']==='done'&&$done['redirect']==='/cover-letters'&&$done['outcome']==='no_offer','With nothing to claim, people go to what they chose.');
    $check($done['suggestion']===null,'No suggestion card is needed after a direct redirect.');
    $r=$call('/welcome');$check($r['status']===303&&$r['location']==='/dashboard','A finished account leaves the welcome page.');
    $check($call('/api/dashboard')['status']===200,'Product APIs open once finished.');
    $check($call('/api/onboarding/answers','POST',['questionId'=>$goal,'option'=>'explore'])['status']===409,'Finished answers cannot be rewritten.');

    // A free package opens later: the finished account is reminded, never held again.
    $offer=['name'=>'Launch trial','description'=>'Fictional trial.','tokens'=>3,'bonusTokens'=>0,'priceMinor'=>0,'currency'=>'MYR','badge'=>'','highlighted'=>false,'active'=>true,'sortOrder'=>20,'features'=>['ai_assist'=>2],'validityDays'=>7,'landingVisible'=>false,'claimEnabled'=>true,'claimStartsAt'=>gmdate('Y-m-d\TH:i:s\Z',time()-60),'claimEndsAt'=>gmdate('Y-m-d\TH:i:s\Z',time()+3600),'claimLimit'=>50];
    $trial=$store->savePackage(null,$offer,$admin);
    $view=$call('/api/onboarding')['json'];
    $check($view['stage']==='done'&&$view['offer']['id']===$trial&&$call('/dashboard')['status']===200,'A later offer is a reminder, not a new hold.');

    // Claim path.
    $second=$person('second@qa.regen.local');(new TermsConsent($db))->record($second,'register');$call=$signIn('second@qa.regen.local');
    $view=$answerAll($call,'first_resume');
    $check($view['stage']==='claim'&&$view['offer']['id']===$trial&&$view['redirect']===null,'The live catalogue decides that a claim comes next.');
    $check(str_ends_with($view['offer']['url'],'#package-offer-'.$trial)&&str_contains($view['offer']['url'],'claim='.$trial),'The offer link targets its card in K-Store.');
    $check($call('/store')['status']===200&&$call('/api/store')['status']===200,'K-Store opens for the claim.');
    $check($call('/dashboard')['location']==='/welcome'&&$call('/api/dashboard')['status']===403,'Everything else stays held until the claim.');
    $check($call('/api/onboarding/decline','POST')['status']===422,'A required claim cannot be skipped.');
    $check($call('/api/store/packages/'.$trial.'/claim','POST',['version'=>99])['status']===409,'A stale claim fails.');
    $check($call('/api/onboarding')['json']['stage']==='claim','A failed claim can be retried.');
    $check($call('/api/store/packages/'.$trial.'/claim','POST',['version'=>1])['status']===200,'The claim succeeds.');
    $check($db->query('SELECT outcome FROM user_onboarding WHERE user_id='.$second)->fetchColumn()==='claimed','The claim finishes onboarding at once.');
    $view=$call('/api/onboarding')['json'];
    $check($view['stage']==='done'&&$view['redirect']==='/dashboard'&&$view['suggestion']['url']==='/builder'&&$view['offer']===null,'After claiming, Overview suggests the chosen step.');
    $check($call('/api/onboarding/dismiss-suggestion','POST')['json']['suggestion']===null,'The suggestion can be dismissed.');

    // Already claimed before onboarding.
    $third=$person('third@qa.regen.local');(new TermsConsent($db))->record($third,'register');(new PackageClaims($db))->claim($trial,$third,1);$call=$signIn('third@qa.regen.local');
    $view=$answerAll($call,'templates');
    $check($view['stage']==='done'&&$view['outcome']==='claimed'&&$view['redirect']==='/templates','Someone who already claimed goes to their choice.');

    // Offers that disappear release the account.
    $fourth=$person('fourth@qa.regen.local');(new TermsConsent($db))->record($fourth,'register');$call=$signIn('fourth@qa.regen.local');
    $check($answerAll($call,'explore')['stage']==='claim','Held while the offer is open.');
    $db->prepare('UPDATE token_packages SET claim_ends_at=UTC_TIMESTAMP()-INTERVAL 1 SECOND,claim_starts_at=UTC_TIMESTAMP()-INTERVAL 1 HOUR WHERE id=?')->execute([$trial]);
    $view=$call('/api/onboarding')['json'];
    $check($view['stage']==='done'&&$view['redirect']==='/dashboard'&&$view['outcome']==='no_offer','An ended offer releases the account to Overview.');
    $db->prepare('UPDATE token_packages SET claim_ends_at=UTC_TIMESTAMP()+INTERVAL 1 HOUR WHERE id=?')->execute([$trial]);
    $fifth=$person('fifth@qa.regen.local');
    $check($flow->claimableOffer($fifth)!==null,'The offer is available again.');
    $policy=$store->policy();$store->savePolicy([...$policy,'enabled'=>false],$admin);
    $check((new Onboarding($db))->claimableOffer($fifth)===null,'A paused store offers nothing.');
    $store->savePolicy([...(new TokenStore($db))->policy(),'enabled'=>true],$admin);
    $db->prepare('UPDATE token_packages SET claim_limit=1 WHERE id=?')->execute([$trial]);
    $check($flow->claimableOffer($fifth)===null,'A fully claimed package offers nothing.');
    $db->prepare('UPDATE token_packages SET claim_limit=50 WHERE id=?')->execute([$trial]);

    // Administration.
    $adminClient=function(string $email,string $password)use($client,$fixture):Closure{
        $c=$client(md5($email).'.admin');$r=$c('/api/admin/auth/login','POST',['email'=>$email,'password'=>$password]);
        $r=$c('/api/admin/auth/two-factor','POST',['code'=>$fixture->adminTwoFactorCode($email)]);
        if($r['status']!==200)throw new RuntimeException('Admin sign-in failed: '.$r['body']);$c('/api/admin/me');return $c;
    };
    $agent=$adminClient('agent@qa.regen.local','Qa-Agent-567890');
    foreach([['/api/admin/onboarding','GET'],['/api/admin/onboarding/responses','GET'],['/api/admin/users/'.$first.'/onboarding','GET'],['/api/admin/onboarding/questions','POST']] as [$path,$method])$check($agent($path,$method,$method==='GET'?null:[])['status']===403,'An unrelated administrator is refused: '.$path);
    $check($call('/api/admin/onboarding')['status']===401,'Candidates cannot read administration data.');
    $boss=$adminClient('jamie@qa.regen.local','Qa-Admin-567891');
    $data=$boss('/api/admin/onboarding')['json'];
    $check($data['totals']['funnel']['started']===4&&$data['totals']['funnel']['claimed']===2&&$data['totals']['funnel']['noOffer']===2,'Totals follow stored records.');
    $google=array_values(array_filter($data['totals']['questions'][0]['answers'],static fn($a)=>$a['en']==='Google Search'))[0];
    $check($google['people']===1&&$google['claimed']===0,'Per-answer counts and claim rates are real.');
    $check(count($data['totals']['details'])===1,'Written notes are listed.');
    $list=$boss('/api/admin/onboarding/responses?status=claimed')['json'];
    $check($list['total']===2&&count($list['items'][0]['answers'])===3,'Per-account answers can be filtered.');
    $check($boss('/api/admin/onboarding/responses?q='.urlencode('first@qa'))['json']['total']===1,'Accounts can be searched.');
    $check($boss('/api/admin/onboarding/responses?q=%25')['json']['total']===0,'Search wildcards are literal.');
    $profile=$boss('/api/admin/users/'.$first.'/onboarding')['json'];
    $check($profile['status']==='no_offer'&&count($profile['answers'])===3&&$profile['claimed']===false,'A user profile shows their answers.');
    $question=$data['questions'][0];
    $body=['titleEn'=>'How did you find us?','titleMs'=>'Bagaimana anda menemui kami?','active'=>true,'version'=>1,'options'=>$question['options']];
    $check($boss('/api/admin/onboarding/questions/'.$source,'PUT',[...$body,'options'=>array_slice($question['options'],1)])['status']===422,'Existing answers cannot be removed.');
    $check($boss('/api/admin/onboarding/questions/'.$source,'PUT',[...$body,'titleMs'=>''])['status']===422,'Both languages are required.');
    $hidden=array_map(static fn($o)=>[...$o,'active'=>$o['key']==='instagram'],$question['options']);
    $check($boss('/api/admin/onboarding/questions/'.$source,'PUT',[...$body,'options'=>$hidden])['status']===422,'At least two answers stay visible.');
    $check($boss('/api/admin/onboarding/questions/'.$source,'PUT',[...$body,'options'=>[...$question['options'],['key'=>'','en'=>'Radio','ms'=>'Radio','active'=>true,'detail'=>false]]])['status']===200,'Questions and new answers can be saved.');
    $check($boss('/api/admin/onboarding/questions/'.$source,'PUT',$body)['status']===409,'A stale edit is refused.');
    $goalData=$data['questions'][2];
    $check($boss('/api/admin/onboarding/questions/'.$goal,'PUT',['titleEn'=>'Goal','titleMs'=>'Matlamat','active'=>true,'version'=>1,'options'=>array_map(static fn($o)=>[...$o,'destination'=>'https://example.test'],$goalData['options'])])['status']===422,'Destinations are limited to known pages.');
    $new=$boss('/api/admin/onboarding/questions','POST',['titleEn'=>'Extra','titleMs'=>'Tambahan','active'=>true,'options'=>[['en'=>'Yes','ms'=>'Ya'],['en'=>'No','ms'=>'Tidak']]]);
    $check($new['status']===201,'A new question can be added.');
    $check($boss('/api/admin/onboarding/order','PUT',['ids'=>[$source]])['status']===409,'Reordering needs every question.');
    $check($boss('/api/admin/onboarding/order','PUT',['ids'=>[$new['json']['id'],$source,$career,$goal]])['status']===200&&(new Onboarding($db))->questions()[0]['id']===$new['json']['id'],'Questions can be reordered.');
    $check($call('/api/dashboard')['status']===200,'A new question never re-holds a finished account.');
    $settings=['enabled'=>true,'requireClaim'=>false,'audience'=>'all','version'=>0];
    $r=$boss('/api/admin/onboarding/settings','PUT',$settings);
    $check($r['status']===428||$r['status']===200,'Settings changes pass through step-up.');
    if($r['status']===428){$boss('/api/admin/auth/step-up','POST',['code'=>$fixture->adminTwoFactorCode('jamie@qa.regen.local')]);$check($boss('/api/admin/onboarding/settings','PUT',$settings)['status']===200,'Settings save after confirming identity.');}
    $check($boss('/api/admin/onboarding/settings','PUT',$settings)['status']===409,'Stale settings are refused.');
    $check((int)$db->query("SELECT COUNT(*) FROM audit_logs WHERE event_type LIKE 'admin.onboarding%'")->fetchColumn()>=4,'Changes are recorded.');

    // Optional claim.
    (new TermsConsent($db))->record($fifth,'register');$call=$signIn('fifth@qa.regen.local');
    $call('/api/onboarding/answers','POST',['questionId'=>$new['json']['id'],'option'=>(new Onboarding($db))->questions()[0]['options'][0]['key']]);
    $view=$answerAll($call,'update_resume');
    $check($view['stage']==='claim'&&$view['claimRequired']===false,'An optional claim is still offered.');
    $view=$call('/api/onboarding/decline','POST')['json'];
    $check($view['stage']==='done'&&$view['outcome']==='declined'&&$view['redirect']==='/dashboard'&&$view['suggestion']['url']==='/builder'&&$view['offer']!==null,'Not now finishes on Overview with the suggestion and reminder.');

    // Audience and master switch.
    $sixth=$person('sixth@qa.regen.local');$db->prepare('UPDATE users SET created_at=UTC_TIMESTAMP()-INTERVAL 10 DAY WHERE id=?')->execute([$sixth]);
    $flow=new Onboarding($db);$flow->saveSettings([...$settings,'audience'=>'new','version'=>1],$admin);
    $check($flow->gate($sixth)===null,'Older accounts are left alone when only new accounts are asked.');
    $seventh=$person('seventh@qa.regen.local');$check($flow->gate($seventh)==='terms','New accounts are asked.');
    $flow->saveSettings([...$settings,'enabled'=>false,'version'=>2],$admin);
    $check($flow->gate($seventh)===null,'Switching onboarding off releases everyone.');
    $export=(new ReGen\AccountRepository($db))->documentExport($first);
    $check(count($export['onboarding']['answers'])===3,'The data export includes answers.');
    $db->prepare('DELETE FROM users WHERE id=?')->execute([$first]);
    $check((int)$db->query('SELECT COUNT(*) FROM user_onboarding_answers WHERE user_id='.$first)->fetchColumn()===0&&(int)$db->query('SELECT COUNT(*) FROM user_onboarding WHERE user_id='.$first)->fetchColumn()===0,'Deleting an account removes its answers.');
    echo "Onboarding stages, holds, claim paths, administration and privacy checks passed ($count assertions; disposable database).\n";
}finally{$fixture->close();}
