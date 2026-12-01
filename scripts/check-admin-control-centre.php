<?php
declare(strict_types=1);
if(PHP_SAPI!=='cli'){http_response_code(404);exit;}
require dirname(__DIR__).'/vendor/autoload.php';
use ReGen\{Config,AdminRepository,AdminAccess,AdminAlertService,UserRepository,AiQuotaService,FeaturePolicy,SupportRepository,NotificationService,EmailVerificationService,ResumeRepository,CoverLetterRepository,RecoveryService,PasswordResetService,OperationsMonitor,AccountRepository};
Config::load(getenv('REGEN_HTTP_FIXTURE_CONFIG') ?: dirname(__DIR__));
if(!in_array(Config::get('app.env'),['development','test','testing'],true)||!in_array(Config::get('db.host'),['localhost','127.0.0.1','::1'],true))throw new RuntimeException('Checks require a local development database.');
$connect=static fn(?string $name=null):PDO=>new PDO('mysql:host='.Config::get('db.host').';port='.Config::get('db.port').($name?';dbname='.$name:'').';charset=utf8mb4',(string)Config::get('db.user'),(string)Config::get('db.password'),[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION,PDO::ATTR_DEFAULT_FETCH_MODE=>PDO::FETCH_ASSOC,PDO::ATTR_EMULATE_PREPARES=>false]);
$server=$connect();$name='regen_admin_test_'.bin2hex(random_bytes(6));$server->exec('CREATE DATABASE `'.$name.'` CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci');$count=0;$keep=in_array('--keep-fixture',$argv,true);$passed=false;
$check=static function(bool $condition,string $message)use(&$count):void{$count++;if(!$condition)throw new RuntimeException($message);};
$reject=static function(callable $call,string $message)use($check):void{try{$call();$check(false,$message);}catch(DomainException|OutOfBoundsException){$check(true,$message);}};
try{
    $db=$connect($name);$db->exec("SET time_zone='+00:00'");$db->exec(file_get_contents(dirname(__DIR__).'/database/schema.sql'));$db->exec("UPDATE feature_prices SET mode='free',token_cost=0 WHERE feature_key='templates'");
    $db->exec(file_get_contents(dirname(__DIR__).'/database/migrations/012_admin_control_centre.sql'));
    $check((int)$db->query('SELECT COUNT(*) FROM admin_permissions')->fetchColumn()===0,'Migration must be additive and grant no access.');
    $admins=new AdminRepository($db);$access=new AdminAccess($db);$super=$admins->findByEmail('admin@regen.com');
    $delegate=$admins->createAdmin(['firstName'=>'Support','lastName'=>'Agent','email'=>'agent@qa.regen.local','password'=>'Qa-Agent-567890','role'=>'admin']);
    $check($access->permissions($admins->findById($delegate))===[],'Delegated accounts must start without modules.');
    $check(count($access->permissions($super))===count(AdminAccess::MODULES)+1,'Super admin must have all modules.');
    $reject(fn()=>$access->save($delegate,['admins']),'Delegated permissions cannot include admin management.');
    $access->save($delegate,['support']);$check($access->permissions($admins->findById($delegate))===['support'],'Module assignment must persist.');
    $alerts = new AdminAlertService($db);
    $alertAccount = $admins->findById($delegate);
    $seedAlert = $db->prepare('INSERT INTO admin_notifications (admin_id,module,title,body,dedupe_key,read_at) VALUES (?,?,?,?,?,?)');
    $seedAlert->execute([$delegate,'support','Unread request','Fixture alert','test-clear-unread',null]);
    $seedAlert->execute([$delegate,'support','Read request','Fixture alert','test-clear-read',gmdate('Y-m-d H:i:s')]);
    $seedAlert->execute([$delegate,'security','Restricted alert','Fixture alert','test-clear-restricted',null]);
    $seedAlert->execute([(int) $super['id'],'support','Another inbox','Fixture alert','test-clear-other',null]);
    $check($access->allows($alertAccount,'/api/admin/alerts','DELETE') && $alerts->inbox($alertAccount)['total']===2,
        'A scoped administrator can clear their own visible alerts.');
    $alerts->clear($alertAccount);
    $alerts->clear($alertAccount);
    $check($alerts->inbox($alertAccount)['total']===0
        && (int)$db->query("SELECT COUNT(*) FROM admin_notifications WHERE dedupe_key IN ('test-clear-restricted','test-clear-other') AND removed_at IS NULL")->fetchColumn()===2,
        'Clearing the inbox hides read and unread alerts while preserving restricted and other accounts’ alerts.');
    $access->save($delegate,[]);$check($access->permissions($admins->findById($delegate))===[],'Revocation must take effect immediately.');
    $check(AdminAccess::moduleForRoute('/api/admin/users/3/delete')==='users'&&AdminAccess::moduleForRoute('/api/admin/settings/ai')==='ai'&&AdminAccess::moduleForRoute('/api/admin/unknown')==='unassigned','Every admin API must map to a module or deny access.');
    $users=new UserRepository($db);$alice=$users->create(['firstName'=>'Amina','lastName'=>'Rahman','email'=>'amina@qa.regen.local','password'=>'Qa-User-567890']);$bob=$users->create(['firstName'=>'Daniel','lastName'=>'Tan','email'=>'daniel@qa.regen.local','password'=>'Qa-User-567890']);
    $uid=(int)$alice['id'];$bid=(int)$bob['id'];$db->prepare('UPDATE users SET email_verified_at=UTC_TIMESTAMP() WHERE id IN (?,?)')->execute([$uid,$bid]);
    $db->prepare("UPDATE users SET account_status='suspended', email_verified_at=NULL WHERE id=?")->execute([$bid]);
    $check($admins->users('qa.regen.local',1,25,'suspended','unverified')['total']===1,'Account filters intersect with search.');
    $check($admins->users('Amina',1,25,'suspended')['total']===0,'An account outside the selected status stays out of results.');
    $db->prepare("UPDATE users SET account_status='active',email_verified_at=UTC_TIMESTAMP() WHERE id=?")->execute([$bid]);
    $access->assign($delegate,['capabilities'=>['users.view'],'purpose'=>'Read account records for fixture checks','version'=>0],(int)$super['id']);
    $reader=$admins->findById($delegate);
    $check($access->allows($reader,'/api/admin/users/'.$uid.'/sessions','GET')&&!$access->allows($reader,'/api/admin/users/'.$uid.'/sessions/1/revoke','POST'),'A reader may inspect recorded sessions but cannot sign out a device.');
    $statement=$db->prepare("INSERT INTO account_sessions (user_id,session_hash,device_label,browser_label,ip_hash,last_seen_at) VALUES (?,?,'Fixture phone','Fixture browser',REPEAT('0',64),UTC_TIMESTAMP())");
    $statement->execute([$uid,str_repeat('a',64)]);$device=(int)$db->lastInsertId();
    $statement->execute([$uid,str_repeat('b',64)]);$otherDevice=(int)$db->lastInsertId();
    $accounts=new AccountRepository($db);
    $reject(fn()=>$accounts->revokeManagedSession($bid,$device,(int)$super['id']),'A session cannot be revoked against a different account.');
    $check($accounts->revokeManagedSession($uid,$device,(int)$super['id']),'The selected device must be signed out.');
    $check(!$accounts->revokeManagedSession($uid,$device,(int)$super['id']),'Signing out an already revoked device is idempotent.');
    $check($db->query('SELECT revoked_at FROM account_sessions WHERE id='.$otherDevice)->fetchColumn()===null,'A device action must leave other sessions intact.');
    $check((int)$db->query("SELECT COUNT(*) FROM audit_logs WHERE event_type='admin.user_session_revoked'")->fetchColumn()===1,'A device action must generate one audit event.');
    $beforeUser=$admins->userById($uid);$userChange=['firstName'=>'Amina','lastName'=>'Rahman','phone'=>'123456789','status'=>'active','aiTokenLimit'=>null];
    $check($admins->updateUser($uid,$userChange,$beforeUser['version']),'Current account version must save.');
    $reject(fn()=>$admins->updateUser($uid,$userChange,$beforeUser['version']),'A stale account panel must not overwrite a concurrent change.');
    $recoveryPolicy=new RecoveryService($db);$recoveryPolicy->savePolicy(['autoEnabled'=>false,'maxPoints'=>5,'intervalMinutes'=>15,'retentionDays'=>30],(int)$super['id']);
    $check($recoveryPolicy->snapshot($uid,'Automatic',null,true)===null,'Automatic history policy must be enforced.');
    $recoveryPolicy->savePolicy(['autoEnabled'=>true,'maxPoints'=>10,'intervalMinutes'=>10,'retentionDays'=>90],(int)$super['id']);
    $features=new FeaturePolicy($db);$feature=$features->all()['cover_letters'];$feature['visible']=false;$features->save('cover_letters',$feature,(int)$super['id']);
    $check(!$features->all()['cover_letters']['available'],'Hidden feature must be unavailable.');
    $reject(fn()=>$features->save('cover_letters',$feature,(int)$super['id']),'Stale changes must not overwrite current feature state.');
    // A8: downtime uses its own windows; availability, automatic reopening and date checks are unchanged.
    $feature=$features->all()['cover_letters'];$feature['visible']=true;$features->save('cover_letters',$feature,(int)$super['id']);
    $window=$features->scheduleDowntime('cover_letters',['startsAt'=>null,'endsAt'=>gmdate('Y-m-d\TH:i:s\Z',time()+600)],(int)$super['id']);
    $check(!$features->all()['cover_letters']['available'],'Active scheduled downtime must deny access.');
    $db->exec('UPDATE feature_downtimes SET starts_at=UTC_TIMESTAMP()-INTERVAL 10 MINUTE, ends_at=UTC_TIMESTAMP()-INTERVAL 1 MINUTE WHERE id='.(int)$window);$check((new FeaturePolicy($db))->all()['cover_letters']['available'],'Expired downtime must reopen automatically.');
    $reject(fn()=>$features->scheduleDowntime('cover_letters',['startsAt'=>gmdate('Y-m-d\TH:i:s\Z',time()+600),'endsAt'=>gmdate('Y-m-d\TH:i:s\Z',time()+60)],(int)$super['id']),'Inverted downtime dates must be rejected.');
    $check(FeaturePolicy::forRoute('/api/cover-letters/2/ai-suggest','POST')===['cover_letters','ai_cover_letter'],'Child AI routes must require their parent feature.');
    $db->prepare('UPDATE users SET ai_token_limit=0 WHERE id=?')->execute([$uid]);$quota=new AiQuotaService($db);$check(!$quota->consume($uid,'assist')['allowed']&&$quota->status($uid)['limit']===0,'A zero user quota must block AI and display zero.');$db->prepare('UPDATE users SET ai_token_limit=NULL WHERE id=?')->execute([$uid]);
    $support=new SupportRepository($db);$ticket=$support->create($uid,['subject'=>'PDF download issue','category'=>'resume','body'=>'My PDF download does not complete. Please help me check it.']);
    $check($support->detail($ticket,$bid)===null,'Another user must never see a ticket.');
    $reject(fn()=>$support->update($ticket,$bid,$bid,['body'=>'I should not be here','version'=>1]),'Another user cannot update a ticket.');
    $check(count($support->listing($uid,'','',1)['items'])===1,'Ticket must appear in its owner inbox.');
    $reject(fn()=>$support->update($ticket,null,(int)$super['id'],['version'=>1,'assignedAdminId'=>$delegate]),'Assignee without support permission must be rejected.');$access->save($delegate,['support']);
    $support->update($ticket,null,(int)$super['id'],['version'=>1,'status'=>'in_progress','assignedAdminId'=>$delegate,'body'=>'Checking export logs.','internalNote'=>true]);
    $check(count($support->detail($ticket,$uid)['messages'])===1&&count($support->detail($ticket,null)['messages'])===2,'Internal notes must be excluded from user responses.');
    $reject(fn()=>$support->update($ticket,null,(int)$super['id'],['version'=>1,'status'=>'closed']),'Conflicting ticket update must be rejected.');
    $support->update($ticket,null,(int)$super['id'],['version'=>2,'status'=>'waiting_user','body'=>'Could you tell us which browser you use?']);
    $support->update($ticket,$uid,$uid,['version'=>3,'body'=>'I am using Chrome.','internalNote'=>true,'priority'=>'urgent','assignedAdminId'=>999]);
    $detail=$support->detail($ticket,$uid);$check($detail['ticket']['status']==='open'&&$detail['ticket']['priority']==='normal'&&count($detail['messages'])===3,'User reply must reopen ticket without changing privileged fields or becoming internal.');
    $notifications=new NotificationService($db);$notifications->savePreferences($bid,['account_email'=>false,'support_email'=>false,'announcement_email'=>false,'security_email'=>true,'in_app_enabled'=>false,'browser_enabled'=>false]);$notifications->savePreferences($uid,['account_email'=>false,'support_email'=>true,'announcement_email'=>false,'security_email'=>true,'in_app_enabled'=>true,'browser_enabled'=>false]);
    $before=(int)$db->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn();$notifications->notify($uid,'account','Profile update','Optional notification.');$check((int)$db->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$before,'Optional email preferences must be respected.');
    $notifications->notify($uid,'security','Security fixture','Required security alert.','/notifications','security-fixture');$check((int)$db->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$before+1,'Explicit security email consent must queue the selected alert.');$notifications->notify($uid,'security','Duplicate','Duplicate message.','/notifications','security-fixture');$check((int)$db->query('SELECT COUNT(*) FROM email_outbox')->fetchColumn()===$before+1,'Idempotent notifications must not duplicate deliveries.');
    $notifications->read($bid,null);$check((int)$notifications->inbox($uid,1)['counts']['unread']>0,'Read operations must respect ownership.');
    $sent=[];$mailer=new EmailVerificationService('http://localhost:8088','testing','support@regen.local','ReGen','',3600,static function($email,$subject,$body,$headers)use(&$sent){$sent[]=$subject;return true;});
    $check($mailer->configured(),'Test transport must be valid and isolated.');$notifications->work($mailer,100);$accepted=count($sent);$notifications->work($mailer,100);$check($accepted>0&&count($sent)===$accepted,'Accepted messages must not send twice.');
    $notifications->campaign(['title'=>'Scheduled service update','body'=>'We will be updating the service this weekend.','audience'=>'active','sendEmail'=>false,'confirmation'=>'SEND NOTIFICATION'],(int)$super['id']);$notifications->work($mailer,100);$notifications->work($mailer,100);$check((int)$db->query("SELECT recipient_count FROM notification_campaigns LIMIT 1")->fetchColumn()===2,'Campaign expansion must count recipients once.');
    $notifications->notify($bid,'security','Failure fixture','Retry this failure.');$failing=new EmailVerificationService('http://localhost:8088','testing','support@regen.local','ReGen','',3600,static fn()=>false);for($i=0;$i<5;$i++){$db->exec("UPDATE email_outbox SET available_at=UTC_TIMESTAMP() WHERE status='pending'");$notifications->work($failing,100);}
    $check((int)$db->query("SELECT COUNT(*) FROM email_outbox WHERE status='failed' AND attempts=5")->fetchColumn()===1,'Mail must stop after five failed attempts.');
    $notifications->notify($bid,'security','Interrupted fixture','Review this message.');$db->exec("UPDATE email_outbox SET status='sending',available_at=UTC_TIMESTAMP()-INTERVAL 20 MINUTE WHERE status='pending'");$notifications->work($mailer,100);$check((int)$db->query("SELECT COUNT(*) FROM email_outbox WHERE status='uncertain'")->fetchColumn()===1,'Interrupted delivery must not be automatically duplicated.');
    $resumes=new ResumeRepository($db);$resume=$resumes->getOrCreatePrimary($uid,$alice,'Amina’s resume');$rid=(int)$resume['id'];$recovery=new RecoveryService($db);$letters=new CoverLetterRepository($db);$letter=$letters->save(null,$uid,$rid,['company'=>'Example Company','role'=>'Analyst','body'=>'Original letter']);$snapshot=$recovery->snapshot($uid,'Before editing',(int)$super['id']);$resumes->saveSection($rid,$uid,'summary','Changed summary');$letters->delete($letter,$uid);$recovery->restore($snapshot,(int)$super['id']);$check($letters->get($letter,$uid)['body']==='Original letter','Deleted letters must restore with original ownership.');$recovery->restore($snapshot,(int)$super['id']);$check($letters->count($uid)===1,'Repeated restore must not duplicate recovered letters.');$check(count($recovery->listing($uid))>=3,'Restore must create a safety copy.');
    $check($recovery->inspect($snapshot)['userId']===$uid&&!array_key_exists('payload',$recovery->inspect($snapshot)),'Recovery inspection must expose metadata only.');
    $_SESSION=['userId'=>$uid];$_SERVER['HTTP_X_DOCUMENT_GENERATION']='0';
    try{$resumes->saveSection($rid,$uid,'summary','Stale content must not overwrite restored data.');$check(false,'Stale editor must be rejected after recovery.');}catch(ReGen\DocumentRecoveryConflict){$check(true,'Recovery generation guarded.');}
    $_SERVER['HTTP_X_DOCUMENT_GENERATION']=(string)ReGen\DocumentWriteGuard::generation($db,$uid);$check($resumes->saveSection($rid,$uid,'summary','A fresh editor can save.'),'Reloaded editor generation must be accepted.');unset($_SESSION,$_SERVER['HTTP_X_DOCUMENT_GENERATION']);
    $notifications->notify($uid,'security','Lost acknowledgement fixture','Review before resending.');$uncertainMailer=new EmailVerificationService('http://localhost:8088','testing','support@regen.local','ReGen','',3600,static function(){throw new ReGen\MailDeliveryUncertain('Lost acknowledgement.');});$notifications->work($uncertainMailer,100);$check((int)$db->query("SELECT COUNT(*) FROM email_outbox WHERE status='uncertain'")->fetchColumn()>=2,'Lost SMTP acknowledgements must not enter automatic retry.');
    $reset=new PasswordResetService($db);$token=$reset->issue($uid);$check($reset->consume($token,'New-Password-567890'),'Valid reset link must change password.');$check(!$reset->consume($token,'Another-Password-567890'),'Password reset links must be single use.');$check($users->verifyPassword('New-Password-567890',$users->findByEmail($alice['email'])),'Reset must save a real password hash.');
    $expired=$reset->issue($uid);$db->exec('UPDATE password_reset_tokens SET expires_at=UTC_TIMESTAMP()-INTERVAL 1 MINUTE');$check(!$reset->consume($expired,'New-Password-567890'),'Expired reset links must fail.');
    $_SERVER['REQUEST_METHOD']='GET';$_SERVER['HTTP_USER_AGENT']='ReGen QA';$_SERVER['REMOTE_ADDR']='127.0.0.1';$monitor=new OperationsMonitor($db);$monitor->recordLanding();$monitor->recordLanding();$landing=$db->query('SELECT COALESCE(SUM(page_views),0) AS views,COALESCE(SUM(visitors),0) AS visitors FROM landing_daily')->fetch();$check((int)$landing['views']===2&&(int)$landing['visitors']===1,'Views and distinct daily visitor estimates must count correctly.');
    $health=array_column((new \ReGen\Admin\Monitoring($db))->checks()['checks'],null,'key');$check($health['database']['status']==='ok','Health data must come from real services.');
    $notifications->notify($bid,'security','Deletion fixture','This record should be removed.');$recovery->snapshot($bid,'Deletion fixture');(new AccountRepository($db))->deleteAccount($bid);$check((int)$db->query('SELECT COUNT(*) FROM user_notifications WHERE user_id='.$bid)->fetchColumn()===0&&(int)$db->query('SELECT COUNT(*) FROM recovery_snapshots WHERE user_id='.$bid)->fetchColumn()===0,'Account deletion must remove notifications and recovery data.');
    $feature=$features->all()['cover_letters'];$feature['downtimeStart']=null;$feature['downtimeEnd']=null;$features->save('cover_letters',$feature,(int)$super['id']);
    $passed=true;
    echo "Admin permissions, downtime, quotas, support ownership, notification delivery, recovery, password reset and analytics checks passed ($count assertions; isolated database).\n";
    if($keep){file_put_contents(dirname(__DIR__).'/tmp/admin-qa-fixture.json',json_encode(['database'=>$name,'userId'=>$uid,'adminId'=>$delegate,'ticketId'=>$ticket,'userEmail'=>$alice['email']],JSON_THROW_ON_ERROR));echo "Retained isolated fixture for browser verification.\n";}
}finally{
    if(!$keep||!$passed){$db=null;if(!preg_match('/^regen_admin_test_[a-f0-9]{12}$/D',$name))throw new RuntimeException('Unsafe cleanup target.');$server->exec('DROP DATABASE `'.$name.'`');}
}
