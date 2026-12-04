<?php
declare(strict_types=1);
namespace ReGen;
use PDO;

final class OperationsMonitor
{
    private static ?PDO $connection=null;
    public function __construct(private readonly PDO $db) { self::$connection=$db; }
    public static function event(string $event): void
    {
        if(!self::$connection)return;
        try {
            // SAMPLE REPEATED REJECTIONS SO HOSTILE TRAFFIC CANNOT FLOOD THE AUDIT TABLE.
            $q=self::$connection->prepare('SELECT id FROM audit_logs WHERE event_type=? AND ip_hash=? AND created_at>UTC_TIMESTAMP()-INTERVAL 1 MINUTE LIMIT 1');
            $q->execute([$event,hash('sha256',RateLimiter::clientIdentity())]);
            if(!$q->fetchColumn())(new AuditLogger(self::$connection))->log($event,'route',Http::path());
        }catch(\Throwable $e){error_log('[Security Telemetry] '.$e::class);}
    }
    public function enforceBlock(): void
    {
        $q=$this->db->prepare('SELECT expires_at FROM security_blocks WHERE identity_hash=? AND expires_at>UTC_TIMESTAMP()'); $q->execute([hash('sha256',RateLimiter::clientIdentity())]);
        if($q->fetchColumn()) { self::event('security.blocked_request'); Http::json(['success'=>false,'message'=>'Access from this network is temporarily restricted. Contact support.'],403); }
    }
    public function security(): array
    {
        $events=$this->db->query("SELECT id,event_type,actor_type,actor_id,ip_hash,user_agent,target_id,created_at FROM audit_logs WHERE (event_type LIKE 'security.%' OR event_type LIKE '%login_failed%') ORDER BY id DESC LIMIT 100")->fetchAll();
        // A readable sentence for each event, in the admin's language (A11).
        $ms = InterfaceText::language() === 'ms';
        foreach ($events as &$event) {
            $info = \ReGen\Admin\ActivityCatalogue::describe((string) $event['event_type']);
            $label = trim(strtr($ms ? $info['ms'] : $info['en'], ['{actor}: ' => '', '{actor} ' => '', '{actor}' => '', ' ({target})' => '', '{target}' => (string) ($event['target_id'] ?? '')]));
            $event['label'] = mb_strtoupper(mb_substr($label, 0, 1)) . mb_substr($label, 1);
        }
        unset($event);
        $counts=$this->db->query("SELECT event_type,COUNT(*) AS count FROM audit_logs WHERE created_at>UTC_TIMESTAMP()-INTERVAL 24 HOUR AND (event_type LIKE 'security.%' OR event_type LIKE '%login_failed%') GROUP BY event_type ORDER BY count DESC")->fetchAll();
        return ['events'=>$events,'counts'=>$counts,'blocks'=>$this->db->query('SELECT identity_hash,label,reason,expires_at,created_at FROM security_blocks WHERE expires_at>UTC_TIMESTAMP() ORDER BY created_at DESC LIMIT 100')->fetchAll(),'incidents'=>$this->incidents($ms)];
    }
    /** Repeats of one problem are one row: the newest record, how often it was seen, and what to do about it. */
    private function incidents(bool $malay): array
    {
        $rows=$this->db->query("SELECT id,incident_key,severity,title,details,status,resolution_note,created_at,updated_at FROM security_incidents ORDER BY status='resolved',id DESC LIMIT 400")->fetchAll();
        $groups=[];
        foreach($rows as $row) {
            $group=IncidentGuide::signature($row['incident_key']).'|'.($row['status']==='resolved'?'resolved':'open');
            if(!isset($groups[$group])) { $groups[$group]=$row+['occurrences'=>0]; }
            $groups[$group]['occurrences']++; $groups[$group]['first_seen']=$row['created_at'];
        }
        $groups=array_slice(array_values($groups),0,50);
        $missing=array_filter(array_map(static fn(array $row): string => IncidentGuide::parse($row['details'])===[] && str_starts_with($row['incident_key'],'runtime:') ? IncidentGuide::reference($row['details']) : '',$groups));
        $logged=IncidentGuide::fromLog($missing);
        $blocked=array_flip($this->db->query('SELECT identity_hash FROM security_blocks WHERE expires_at>UTC_TIMESTAMP()')->fetchAll(PDO::FETCH_COLUMN));
        $gaps=null;
        foreach($groups as &$row) {
            $diagnostics=IncidentGuide::parse($row['details']) ?: ($logged[IncidentGuide::reference($row['details'])] ?? []);
            $row['guide']=IncidentGuide::describe($row['incident_key'],$row['details'],$diagnostics,$malay);
            // Say what the database lacks right now: an old record may name nothing, and the upgrade may already be done.
            if(($row['guide']['kind']??'')==='db_schema' && $row['status']!=='resolved') {
                $gaps??=(new SchemaReadiness($this->db))->coreMissing();
                $row['guide']['meaning'].=$gaps===[]
                    ? ($malay?' Semakan pangkalan data tidak menemui apa-apa yang kurang sekarang.':' The database check finds nothing missing now.')
                    : ($malay?' Belum ada sekarang: ':' Missing right now: ').implode(', ',$gaps).'.';
            }
            if(($row['guide']['kind']??'')==='login') {
                $row['networkHash']=$this->networkHash($row['incident_key']);
                $row['networkBlocked']=$row['networkHash']!==null && isset($blocked[$row['networkHash']]);
            }
            unset($row['incident_key']);
        }
        unset($row);
        return $groups;
    }
    private function networkHash(string $key): ?string
    {
        if(!preg_match('/^login:([a-f0-9]{32}):/',$key,$match))return null;
        $q=$this->db->prepare("SELECT ip_hash FROM audit_logs WHERE ip_hash LIKE ? AND event_type LIKE '%login_failed%' ORDER BY id DESC LIMIT 1");
        $q->execute([$match[1].'%']);
        return $q->fetchColumn() ?: null;
    }
    private function incident(int $id): array
    {
        $q=$this->db->prepare('SELECT id,incident_key,details,status FROM security_incidents WHERE id=?'); $q->execute([$id]);
        return $q->fetch() ?: throw new \DomainException('Issue not found.');
    }
    /** One note for a record and, when asked, every unresolved repeat of the same problem. */
    public function followUp(int $id,string $status,string $note,int $adminId,bool $repeats): int
    {
        $row=$this->incident($id);
        $sql='UPDATE security_incidents SET status=?,resolution_note=?,updated_by=?,updated_at=UTC_TIMESTAMP() WHERE id=?';
        $params=[$status,$note,$adminId,$id];
        if($repeats) { $sql.=" OR (incident_key LIKE ? AND status<>'resolved')"; $params[]=addcslashes(IncidentGuide::signature($row['incident_key']),'%_\\').':%'; }
        $q=$this->db->prepare($sql); $q->execute($params);
        return $q->rowCount();
    }
    /** Looks again at conditions that can be measured. Returns false while the problem is still there. */
    public function recheck(int $id,int $adminId,bool $malay): bool
    {
        $row=$this->incident($id);
        $diagnostics=IncidentGuide::parse($row['details']) ?: (IncidentGuide::fromLog([IncidentGuide::reference($row['details'])])[IncidentGuide::reference($row['details'])] ?? []);
        $count=fn(string $sql): int => (int)$this->db->query($sql)->fetchColumn();
        $cleared=match(IncidentGuide::kind($row['incident_key'],$diagnostics)) {
            'db_schema'=>(new SchemaReadiness($this->db))->coreMissing()===[] && $this->exists((string)($diagnostics['object']??''),(int)($diagnostics['databaseCode']??0)),
            'db_connection'=>$count('SELECT 1')===1,
            'mail'=>$count("SELECT COUNT(*) FROM email_outbox WHERE status IN ('failed','uncertain')")===0,
            'worker'=>$count("SELECT COUNT(*) FROM email_outbox WHERE status='pending' AND available_at<UTC_TIMESTAMP()-INTERVAL 15 MINUTE")===0,
            'storage'=>(float)disk_free_space(Storage::directory('cache'))>=512*1024*1024,
            'audit'=>!is_file($file=dirname(__DIR__,2).'/storage/audit/fallback.ndjson') || filesize($file)===0,
            'live'=>$count('SELECT COALESCE(MAX(failures),0) FROM realtime_delivery_state')===0,
            'login'=>($hash=$this->networkHash($row['incident_key']))===null || $count("SELECT COUNT(*) FROM audit_logs WHERE ip_hash=".$this->db->quote($hash)." AND event_type IN ('auth.login_failed','admin.login_failed') AND created_at>UTC_TIMESTAMP()-INTERVAL 15 MINUTE")<5,
            default=>throw new \DomainException('This issue cannot be checked automatically.'),
        };
        if($cleared) $this->followUp($id,'resolved',$malay?'Disemak daripada Pemantau keselamatan: keadaan sudah pulih.':'Checked from Security monitor: the condition has cleared.',$adminId,true);
        return $cleared;
    }
    /** Rechecks each open problem once, newest first, as many as the page lists. */
    public function recheckAll(int $adminId,bool $malay): array
    {
        $seen=[];$result=['cleared'=>0,'still'=>0,'manual'=>0];
        foreach($this->db->query("SELECT id,incident_key FROM security_incidents WHERE status<>'resolved' ORDER BY id DESC LIMIT 5000")->fetchAll() as $row) {
            $signature=IncidentGuide::signature($row['incident_key']);
            if(isset($seen[$signature]))continue;
            $seen[$signature]=true;
            // A check that cannot read its table must not stop the others; that problem stays open.
            try { $result[$this->recheck((int)$row['id'],$adminId,$malay)?'cleared':'still']++; }
            catch(\DomainException) { $result['manual']++; }
            catch(\PDOException) { $result['still']++; }
            if(count($seen)>=50)break;
        }
        return $result;
    }
    /** True when the table or column named by an old error is now present (or none was named). */
    private function exists(string $object,int $code): bool
    {
        if($object==='')return true;
        $parts=explode('.',$object); $name=end($parts);
        $q=$this->db->prepare($code===1146
            ? 'SELECT COUNT(*) FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name=?'
            : 'SELECT COUNT(*) FROM information_schema.columns WHERE table_schema=DATABASE() AND column_name=?');
        $q->execute([$name]);
        return (int)$q->fetchColumn()>0;
    }
    public function block(array $body,int $adminId): void
    {
        $hash=(string)($body['identityHash']??'');
        if(!preg_match('/^[a-f0-9]{64}$/D',$hash))throw new \DomainException('Select a recorded network identity.');
        if(hash_equals($hash,hash('sha256',RateLimiter::clientIdentity())))throw new \DomainException('You cannot block your current network.');
        $q=$this->db->prepare("SELECT id FROM audit_logs WHERE ip_hash=? AND (event_type LIKE 'security.%' OR event_type LIKE '%login_failed%') LIMIT 1"); $q->execute([$hash]);
        if(!$q->fetchColumn())throw new \DomainException('Network identity must come from a security event.');
        $reason=Sanitizer::cleanText($body['reason']??'',false,300); if($reason==='')throw new \DomainException('Enter a reason for the block.');
        $hours=max(1,min(168,(int)($body['hours']??1)));
        $this->db->prepare('INSERT INTO security_blocks (identity_hash,label,reason,expires_at,created_by) VALUES (?,?,?,?,?) ON DUPLICATE KEY UPDATE reason=VALUES(reason),expires_at=VALUES(expires_at),created_by=VALUES(created_by)')->execute([$hash,'Network '.substr($hash,0,10),$reason,gmdate('Y-m-d H:i:s',time()+$hours*3600),$adminId]);
    }
    public function unblock(string $hash): void { $this->db->prepare('DELETE FROM security_blocks WHERE identity_hash=?')->execute([$hash]); }
    public function recordLanding(): void
    {
        if(Http::method()!=='GET' || preg_match('/bot|crawler|spider|preview|headless/i',(string)($_SERVER['HTTP_USER_AGENT']??'')))return;
        $keyPath=Storage::directory('analytics').'/identity-key';
        $handle=fopen($keyPath,'c+'); if(!$handle)throw new \RuntimeException('Analytics unavailable.');
        try { if(!flock($handle,LOCK_EX))throw new \RuntimeException('Analytics unavailable.'); $key=stream_get_contents($handle); if(!$key) { $key=bin2hex(random_bytes(32)); fwrite($handle,$key); fflush($handle); } } finally { flock($handle,LOCK_UN); fclose($handle); }
        $day=gmdate('Y-m-d'); $hash=hash_hmac('sha256',$day.'|'.RateLimiter::clientIdentity().'|'.mb_substr((string)($_SERVER['HTTP_USER_AGENT']??''),0,200),$key);
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('INSERT IGNORE INTO landing_visitors (day,visitor_hash) VALUES (?,?)'); $q->execute([$day,$hash]); $unique=$q->rowCount();
            $this->db->prepare('INSERT INTO landing_daily (day,page_views,visitors) VALUES (?,1,?) ON DUPLICATE KEY UPDATE page_views=page_views+1,visitors=visitors+VALUES(visitors)')->execute([$day,$unique]);
            $this->db->commit();
        } catch(\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack(); throw $e; }
        try {
            $own = strtolower((string) preg_replace('/^www\./', '', (string) parse_url((string) Config::get('app.url', ''), PHP_URL_HOST)));
            $from = TrafficSource::classify($_GET, (string) ($_SERVER['HTTP_REFERER'] ?? ''), $own);
            $this->db->prepare('INSERT INTO landing_source_daily (day,source,medium,campaign,page_views,visitors) VALUES (?,?,?,?,1,?) ON DUPLICATE KEY UPDATE page_views=page_views+1,visitors=visitors+VALUES(visitors)')
                ->execute([$day, $from['source'], $from['medium'], $from['campaign'], $unique]);
        } catch(\Throwable) { /* Source counts are optional; the page and the daily totals must never fail because of them. */ }
        if(random_int(1,100)===1)$this->db->exec('DELETE FROM landing_visitors WHERE day<UTC_DATE()-INTERVAL 30 DAY LIMIT 1000');
    }
}
