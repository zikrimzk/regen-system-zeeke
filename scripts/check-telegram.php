<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli')exit;
$root=dirname(__DIR__);require $root.'/vendor/autoload.php';require __DIR__.'/fixtures/StoreHttpFixture.php';
use ReGen\{AdminRoutes,Config,Routes,TelegramFeed,TelegramNotifier,UserRepository,SupportRepository};

$count=0;
$check=static function(bool $ok,string $message)use(&$count):void{$count++;if(!$ok)throw new RuntimeException($message);};

// Access rules, quiet hours and formatting. With --integration, a disposable database is also created and dropped.
$check(AdminRoutes::capabilities('/api/admin/telegram','GET')===['system.view'],'Viewing needs system access.');
$check(AdminRoutes::capabilities('/api/admin/telegram/settings','PUT')===['system.view','system.manage'],'Saving needs change access.');
foreach(['test','report','run','retry'] as $action)$check(AdminRoutes::capabilities('/api/admin/telegram/'.$action,'POST')===['system.view','system.manage'],'Sending needs change access: '.$action);
$check(AdminRoutes::requiresStepUp('/api/admin/telegram/settings','PUT'),'The destination cannot change without a fresh code.');
$check(Routes::page('/admin/telegram')!==null,'The settings page has a route.');
$quiet=['quietEnabled'=>true,'quietStart'=>'23:00','quietEnd'=>'07:00'];
$at=static fn(string $local):int=>(new DateTimeImmutable($local,new DateTimeZone(TelegramFeed::ZONE)))->getTimestamp();
$check(TelegramNotifier::quiet($quiet,$at('2026-12-04 23:30'))&&TelegramNotifier::quiet($quiet,$at('2026-12-04 06:59'))&&!TelegramNotifier::quiet($quiet,$at('2026-12-04 07:00')),'Quiet hours cross midnight.');
$check(!TelegramNotifier::quiet(['quietEnabled'=>false]+$quiet,$at('2026-12-04 23:30')),'Quiet hours can be off.');
$check(TelegramFeed::localTime('2026-12-04 16:30:00')==='Sat, 5 Dec 2026, 12:30 AM','Times are shown in Malaysia time.');
$check(TelegramFeed::money(123450)==='RM1,234.50','Money is shown in ringgit.');
if(!in_array('--integration',$argv,true)){echo "Telegram checks passed ($count assertions; unit only, no database).\n";exit(0);}

$fixture=new StoreHttpFixture($root);
$client=static function(string $jar)use($fixture):Closure{
    $csrf='';
    return static function(string $path,string $method='GET',?array $body=null)use($fixture,$jar,&$csrf):array{
        $h=curl_init($fixture->base.$path);$headers=['Accept: application/json'];
        if($body!==null)$headers[]='Content-Type: application/json';
        if($csrf!=='')$headers[]='X-CSRF-Token: '.$csrf;
        curl_setopt_array($h,[CURLOPT_RETURNTRANSFER=>true,CURLOPT_COOKIEFILE=>$fixture->directory.'/'.$jar,CURLOPT_COOKIEJAR=>$fixture->directory.'/'.$jar,CURLOPT_TIMEOUT=>20,CURLOPT_CUSTOMREQUEST=>$method,CURLOPT_HTTPHEADER=>$headers]);
        if($body!==null)curl_setopt($h,CURLOPT_POSTFIELDS,json_encode($body===[]?new stdClass():$body));
        $raw=(string)curl_exec($h);$status=curl_getinfo($h,CURLINFO_RESPONSE_CODE);curl_setopt($h,CURLOPT_COOKIELIST,'FLUSH');unset($h);
        $json=json_decode($raw,true)??[];if(isset($json['csrfToken']))$csrf=$json['csrfToken'];
        return ['status'=>$status,'json'=>$json,'body'=>$raw];
    };
};
try{
    $f=$fixture->start();
    $db=new PDO('mysql:host='.Config::get('db.host').';port='.Config::get('db.port').';dbname='.$f['database'].';charset=utf8mb4',Config::get('db.user'),Config::get('db.password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false,PDO::MYSQL_ATTR_INIT_COMMAND=>"SET time_zone='+00:00'"]);
    // The migration must be safe to run again.
    $db->exec(file_get_contents($root.'/database/migrations/045_telegram.sql'));
    $admin=(int)$db->query("SELECT id FROM admins WHERE email='jamie@qa.regen.local'")->fetchColumn();

    $sent=[];$reply=['ok'=>true,'error'=>'','retryAfter'=>0];
    $telegram=new TelegramNotifier($db,$root,static function(string $token,array $payload)use(&$sent,&$reply):array{if($reply['ok'])$sent[]=$payload;return $reply;});
    $token='123456789:'.str_repeat('Ab1_-',7);
    $settings=['version'=>0,'enabled'=>true,'token'=>$token,'chatId'=>'-1001234567890','events'=>array_fill_keys(TelegramNotifier::EVENTS,true),
        'errorLevel'=>'all','reportTime'=>'23:55','includeEmail'=>false,'quietEnabled'=>false,'quietStart'=>'23:00','quietEnd'=>'07:00'];
    foreach([['token'=>'nope'],['chatId'=>'group name'],['reportTime'=>'09:00'],['events'=>[]],['enabled'=>'yes'],['token'=>'','chatId'=>'']] as $bad){
        try{$telegram->save(array_replace($settings,$bad),$admin);$check(false,'Invalid settings saved: '.json_encode($bad));}catch(DomainException){$check(true,'');}
    }
    $check($telegram->work()===['queued'=>0,'sent'=>0,'failed'=>0],'Nothing is read or sent while off.');
    // Existing accounts belong to the time before notifications were switched on.
    $db->exec('UPDATE users SET created_at=created_at-INTERVAL 3 DAY');
    $telegram->save($settings,$admin);
    $stored=(string)$db->query("SELECT payload FROM operations_settings WHERE setting_key='telegram'")->fetchColumn();
    $check(!str_contains($stored,$token),'The token is stored encrypted.');
    $public=$telegram->publicSettings();
    $check($public['tokenSet']===true&&!isset($public['token']),'The token is never returned.');
    $audit=(string)$db->query("SELECT metadata FROM audit_logs WHERE event_type='admin.telegram_settings_updated' ORDER BY id DESC LIMIT 1")->fetchColumn();
    $check($audit!==''&&!str_contains($audit,$token),'The change is recorded without the token.');
    try{$telegram->save($settings,$admin);$check(false,'Stale save accepted.');}catch(ReGen\ConcurrentUpdate){$check(true,'');}
    $check($telegram->work()['queued']===0,'Old records are not replayed.');

    $person=(new UserRepository($db))->create(['firstName'=>'Nur <Aina>','lastName'=>'& Ali','email'=>'aina@qa.regen.local','password'=>'Qa-Person-567890']);
    $id=(int)$person['id'];
    $question=(int)$db->query("SELECT id FROM onboarding_questions WHERE question_key='source'")->fetchColumn();
    $db->prepare('INSERT INTO user_onboarding (user_id,answered_at,completed_at,outcome) VALUES (?,UTC_TIMESTAMP(),UTC_TIMESTAMP(),\'claimed\')')->execute([$id]);
    $db->prepare("INSERT INTO user_onboarding_answers (user_id,question_id,option_key,option_label,detail) VALUES (?,?,'other','Other','Radio <ad>')")->execute([$id,$question]);
    $package=(int)$db->query('SELECT id FROM token_packages ORDER BY id LIMIT 1')->fetchColumn();
    $db->prepare('INSERT INTO package_claims (package_id,user_id) VALUES (?,?)')->execute([$package,$id]);
    $order=$db->prepare("INSERT INTO payment_orders (reference,user_id,package_id,package_version,package_name,benefits_json,amount_minor,currency,gateway_mode,request_key,state,link_expires_at,paid_at) VALUES (?,?,?,1,'Room to grow','{}',2900,'MYR',?,?,?,UTC_TIMESTAMP(),?)");
    $order->execute(['RG-'.str_repeat('a',32),$id,$package,'live','11111111-1111-4111-8111-111111111111','paid',gmdate('Y-m-d H:i:s')]);
    $order->execute(['RG-'.str_repeat('b',32),$id,$package,'sandbox','22222222-2222-4222-8222-222222222222','failed',null]);
    $tickets=new SupportRepository($db);
    $ticket=$tickets->create($id,['subject'=>'Cannot download PDF','body'=>'SECRET-BODY the download button does nothing.','category'=>'technical']);
    $tickets->update($ticket,$id,$id,['version'=>1,'body'=>'Still broken today.']);
    $db->exec("INSERT INTO security_incidents (incident_key,severity,title,details) VALUES ('qa:1','medium','Email delivery needs attention','3 emails need investigation.')");

    $first=$telegram->work();
    $events=$db->query("SELECT event FROM telegram_outbox WHERE status='sent' ORDER BY event")->fetchAll(PDO::FETCH_COLUMN);
    $check($events===['claim','error','onboarding','payment','paymentFailed','registration','ticket','ticketReply']&&$first['sent']===8,'Each new record is announced once: '.implode(',',$events));
    $text=implode("\n---\n",array_column($sent,'text'));
    $check(str_contains($text,'Nur &lt;Aina&gt; &amp; Ali')&&str_contains($text,'Radio &lt;ad&gt;'),'Typed text is escaped.');
    $check(str_contains($text,'User ID:</b> #'.$id)&&str_contains($text,'Total users:</b> 3')&&str_contains($text,'RM29.00')&&str_contains($text,'(TEST)'),'Figures are included.');
    $check(!str_contains($text,'SECRET-BODY')&&!str_contains($text,'aina@qa'),'Ticket text and email stay private by default.');
    $check((int)$db->query("SELECT COUNT(*) FROM telegram_outbox WHERE status='sent' AND body<>''")->fetchColumn()===0,'Delivered text is cleared.');
    $check($telegram->work()===['queued'=>0,'sent'=>0,'failed'=>0],'Running again sends nothing twice.');

    // Refunds: announced when they happen, once.
    $db->exec("UPDATE payment_orders SET refunded_minor=900 WHERE reference='RG-".str_repeat('a',32)."'");
    $check($telegram->work()['sent']===1&&$telegram->work()['sent']===0,'A refund is announced once.');

    // Failure, rate limit, retry.
    $telegram->queue('error','qa:fail',['one']);$telegram->queue('error','qa:after',['two']);
    $reply=['ok'=>false,'error'=>'Bad Request: chat not found','retryAfter'=>0];
    $check($telegram->deliver()===['sent'=>0,'failed'=>1],'A refusal stops the batch.');
    $row=$db->query("SELECT status,attempts,error,body FROM telegram_outbox WHERE dedupe_key='qa:fail'")->fetch();
    $check($row['status']==='pending'&&(int)$row['attempts']===1&&$row['error']==='Bad Request: chat not found'&&$row['body']==='one','The reason is kept for retry.');
    $reply=['ok'=>false,'error'=>'Too Many Requests','retryAfter'=>30];
    $telegram->deliver();
    $check((int)$db->query("SELECT attempts FROM telegram_outbox WHERE dedupe_key='qa:after'")->fetchColumn()===0,'A rate limit does not use up attempts.');
    $db->exec("UPDATE telegram_outbox SET status='failed' WHERE status='pending'");
    $reply=['ok'=>true,'error'=>'','retryAfter'=>0];
    $check($telegram->retryFailed()===2&&$telegram->deliver()['sent']===2,'Failed messages can be retried.');

    // Daily report: nothing before its time, once after it, and caught up after a missed night.
    $db->exec("UPDATE operations_settings SET payload=JSON_SET(payload,'$.since.report','2020-01-01 00:00:00') WHERE setting_key='telegram'");
    $db->exec("DELETE FROM telegram_outbox WHERE event='report'");
    $feed=new TelegramFeed($db,$telegram);
    $today=(new DateTimeImmutable('now',new DateTimeZone(TelegramFeed::ZONE)))->format('Y-m-d');
    $yesterday=(new DateTimeImmutable($today,new DateTimeZone(TelegramFeed::ZONE)))->modify('-1 day')->format('Y-m-d');
    $reports=static fn():array=>$db->query("SELECT dedupe_key FROM telegram_outbox WHERE event='report' ORDER BY id")->fetchAll(PDO::FETCH_COLUMN);
    $feed->collect($at($today.' 12:00'));
    $check($reports()===['report:'.$yesterday],'A missed report is sent the next day.');
    $feed->collect($at($today.' 23:56'));$feed->collect($at($today.' 23:58'));
    $check($reports()===['report:'.$yesterday,'report:'.$today],'Tonight’s report is queued once.');
    $report=implode("\n",$feed->report($today));
    foreach(['Kerjayaku daily report','New users:</b> 1','Total users:</b> 3','Paid transactions:</b> 1','Sales:</b> RM29.00','Refunded on these sales:</b> RM9.00','Claimed:</b> 1','New tickets:</b> 1','Issues recorded:</b> 1','(Malaysia time)'] as $line)$check(str_contains($report,$line),'Report line: '.$line."\n".$report);

    // Switching a type off, then on again, skips what happened in between.
    $current=$telegram->publicSettings();
    $off=array_replace($settings,['version'=>$current['version'],'token'=>'','events'=>array_replace($settings['events'],['registration'=>false])]);
    $telegram->save($off,$admin);
    (new UserRepository($db))->create(['firstName'=>'Quiet','lastName'=>'Person','email'=>'quiet@qa.regen.local','password'=>'Qa-Person-567890']);
    $db->exec("UPDATE users SET created_at=created_at-INTERVAL 1 MINUTE WHERE email='quiet@qa.regen.local'");
    $telegram->save(array_replace($settings,['version'=>$current['version']+1,'token'=>'']),$admin);
    $check($telegram->settings()['token']!==''&&$telegram->work()['queued']===0,'The token is kept and skipped records stay skipped.');

    // Administration over HTTP.
    $anonymous=$client('anon.cookies');
    $check($anonymous('/api/admin/telegram')['status']===401,'Signing in is required.');
    $signIn=function(string $email,string $password)use($client,$fixture):Closure{
        $call=$client(md5($email).'.cookies');$r=$call('/api/admin/auth/login','POST',['email'=>$email,'password'=>$password]);
        if(($r['json']['twoFactor']??'')==='challenge')$r=$call('/api/admin/auth/two-factor','POST',['code'=>$fixture->adminTwoFactorCode($email)]);
        $me=$call('/api/admin/me');if($me['status']!==200)throw new RuntimeException('Admin sign-in failed: '.$r['body'].$me['body']);return $call;
    };
    $agent=$signIn('agent@qa.regen.local','Qa-Agent-567890');
    $check($agent('/api/admin/telegram')['status']===403&&$agent('/api/admin/telegram/test','POST',[])['status']===403,'An unrelated administrator is refused.');
    $boss=$signIn('jamie@qa.regen.local','Qa-Admin-567891');
    $view=$boss('/api/admin/telegram');
    $check($view['status']===200&&$view['json']['settings']['tokenSet']===true&&!str_contains($view['body'],$token)&&count($view['json']['status']['recent'])>0,'The page loads without the token.');
    $body=array_replace($settings,['version'=>$view['json']['settings']['version'],'token'=>'','enabled'=>false]);
    $r=$boss('/api/admin/telegram/settings','PUT',$body);
    if($r['status']===428){$boss('/api/admin/auth/step-up','POST',['code'=>$fixture->adminTwoFactorCode('jamie@qa.regen.local')]);$r=$boss('/api/admin/telegram/settings','PUT',$body);}
    $check($r['status']===200,'Settings save after confirming identity: '.$r['body']);
    $check($boss('/api/admin/telegram/run','POST',[])['status']===422,'Nothing is sent while off.');

    // The scheduled job still works and reports Telegram.
    $db->exec('DROP TABLE telegram_outbox');
    $check($boss('/api/admin/telegram')['status']===503,'A missing migration is explained.');
    $check($boss('/api/admin/me')['status']===200,'The rest of administration is unaffected.');
    echo "Telegram checks passed ($count assertions; disposable database, fake Telegram, nothing sent).\n";
}finally{$fixture->close();}
