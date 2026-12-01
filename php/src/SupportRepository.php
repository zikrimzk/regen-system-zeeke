<?php
declare(strict_types=1);
namespace ReGen;
use PDO;

final class SupportRepository
{
    public const STATUSES = ['open','in_progress','waiting_user','resolved','closed'];
    public const CATEGORIES = ['account','ai','resume','cover_letter','billing','technical','other'];
    public function __construct(private readonly PDO $db) {}
    public function listing(?int $userId, string $status, string $search, int $page): array
    {
        $where=[]; $params=[];
        if ($userId !== null) { $where[]='t.user_id=?'; $params[]=$userId; }
        if ($status==='awaiting_staff')$where[]="t.status IN ('open','in_progress')";
        if (in_array($status,self::STATUSES,true)) { $where[]='t.status=?'; $params[]=$status; }
        if ($search !== '') { $where[]='(t.subject LIKE ? OR u.email LIKE ? OR CAST(t.id AS CHAR)=?)'; $params[]='%'.$search.'%'; $params[]='%'.$search.'%'; $params[]=$search; }
        $sql=' FROM support_tickets t JOIN users u ON u.id=t.user_id'.($where?' WHERE '.implode(' AND ',$where):'');
        $q=$this->db->prepare('SELECT COUNT(*)'.$sql); $q->execute($params); $total=(int)$q->fetchColumn();
        $q=$this->db->prepare('SELECT t.*,u.first_name,u.last_name,u.email'.$sql.' ORDER BY t.updated_at DESC,t.id DESC LIMIT 25 OFFSET '.(max(0,min(10000,$page-1))*25)); $q->execute($params);
        return ['items'=>$q->fetchAll(),'total'=>$total];
    }
    /** A9: queues and filters for administrators. */
    public const QUEUES = ['needs_reply', 'mine', 'unassigned', 'breached', 'waiting', 'done', 'all'];

    public function queue(array $input, int $adminId, int $page): array
    {
        $sla = (new SupportConfiguration($this->db))->get()['sla'];
        $queue = in_array($input['queue'] ?? '', self::QUEUES, true) ? $input['queue'] : 'needs_reply';
        $lastAuthor = "(SELECT m.author_type FROM support_messages m WHERE m.ticket_id=t.id AND m.internal_note=0 ORDER BY m.id DESC LIMIT 1)";
        $active = "t.status IN ('open','in_progress','waiting_user')";
        $queues = [
            'needs_reply' => "t.status IN ('open','in_progress') AND $lastAuthor='user'",
            'mine' => "$active AND t.assigned_admin_id=" . (int) $adminId,
            'unassigned' => "$active AND t.assigned_admin_id IS NULL",
            'breached' => SupportSla::breachedSql($sla),
            'waiting' => "t.status='waiting_user'",
            'done' => "t.status IN ('resolved','closed')",
            'all' => '1=1',
        ];
        $where = [$queues[$queue]];
        $params = [];
        if (in_array($input['priority'] ?? '', ['low', 'normal', 'high', 'urgent'], true)) { $where[] = 't.priority=?'; $params[] = $input['priority']; }
        if (in_array($input['category'] ?? '', self::CATEGORIES, true)) { $where[] = 't.category=?'; $params[] = $input['category']; }
        $assignee = filter_var($input['assignee'] ?? null, FILTER_VALIDATE_INT);
        if ($assignee) { $where[] = 't.assigned_admin_id=?'; $params[] = $assignee; }
        $search = Sanitizer::cleanText($input['search'] ?? '', false, 100);
        if ($search !== '') {
            $like = '%' . addcslashes($search, '%_\\') . '%';
            $where[] = "(t.subject LIKE ? OR u.email LIKE ? OR CONCAT(u.first_name,' ',u.last_name) LIKE ? OR CAST(t.id AS CHAR)=?)";
            array_push($params, $like, $like, $like, ltrim($search, '#'));
        }
        $from = ' FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE ' . implode(' AND ', $where);
        $count = $this->db->prepare('SELECT COUNT(*)' . $from);
        $count->execute($params);
        $total = (int) $count->fetchColumn();
        $page = max(1, min($page, max(1, (int) ceil($total / 25))));
        $order = match ($input['sort'] ?? 'due') {
            'updated' => 't.updated_at DESC, t.id DESC',
            'oldest' => 't.created_at ASC, t.id ASC',
            default => "t.status IN ('resolved','closed'), (CASE WHEN t.first_response_at IS NULL THEN " . SupportSla::dueSql($sla, 'first') . ' ELSE ' . SupportSla::dueSql($sla, 'resolve') . ' END) ASC, t.id ASC',
        };
        $rows = $this->db->prepare("SELECT t.id,t.user_id,t.subject,t.category,t.priority,t.status,t.assigned_admin_id,t.version,t.created_at,t.updated_at,t.first_response_at,t.resolved_at,
            u.first_name,u.last_name,u.email,u.language,$lastAuthor AS last_author,
            (SELECT MAX(m.created_at) FROM support_messages m WHERE m.ticket_id=t.id AND m.internal_note=0) AS last_message_at,
            (SELECT CONCAT(a.first_name,' ',a.last_name) FROM admins a WHERE a.id=t.assigned_admin_id) AS assignee_name" . $from . " ORDER BY $order LIMIT 25 OFFSET " . (($page - 1) * 25));
        $rows->execute($params);
        $items = array_map(static fn(array $row): array => [...$row, 'sla' => SupportSla::state($row, $sla)], $rows->fetchAll());
        $counts = [];
        foreach (['needs_reply', 'mine', 'unassigned', 'breached'] as $key) {
            $counts[$key] = (int) $this->db->query('SELECT COUNT(*) FROM support_tickets t WHERE ' . $queues[$key])->fetchColumn();
        }
        return ['items' => $items, 'total' => $total, 'page' => $page, 'pageSize' => 25, 'queue' => $queue, 'counts' => $counts, 'sla' => $sla];
    }

    public function detail(int $id, ?int $userId, int $messagePage = 1): ?array
    {
        $q=$this->db->prepare('SELECT t.*,u.first_name,u.last_name,u.email FROM support_tickets t JOIN users u ON u.id=t.user_id WHERE t.id=?'.($userId !== null?' AND t.user_id=?':'')); $q->execute($userId!==null?[$id,$userId]:[$id]); $ticket=$q->fetch();
        if (!$ticket) return null;
        $where='ticket_id=?'.($userId!==null?' AND internal_note=0':'');
        $q=$this->db->prepare('SELECT COUNT(*) FROM support_messages WHERE '.$where);$q->execute([$id]);$total=(int)$q->fetchColumn();$messagePage=max(1,min(max(1,(int)ceil($total/20)),$messagePage));
        $q=$this->db->prepare('SELECT id,author_type,author_id,internal_note,body,created_at FROM support_messages WHERE '.$where.' ORDER BY id DESC LIMIT 20 OFFSET '.(($messagePage-1)*20)); $q->execute([$id]);
        $result=['ticket'=>$ticket,'messages'=>array_reverse($q->fetchAll()),'messagePagination'=>['page'=>$messagePage,'pages'=>max(1,(int)ceil($total/20)),'total'=>$total]];
        if($userId===null){
            $ticket['clientContext']=json_decode((string)($ticket['client_context']??'{}'),true)?:[];
            $ticket['sla']=SupportSla::state($ticket,(new SupportConfiguration($this->db))->get()['sla']);
            $language=$this->db->prepare('SELECT language FROM users WHERE id=?');$language->execute([(int)$ticket['user_id']]);$ticket['language']=$language->fetchColumn()?:null;
            $result['ticket']=$ticket;
            $names=$this->db->query("SELECT id,CONCAT(first_name,' ',last_name) FROM admins")->fetchAll(PDO::FETCH_KEY_PAIR);
            foreach($result['messages'] as &$message) $message['author_name']=$message['author_type']==='admin'?($names[(int)$message['author_id']]??null):null;
            unset($message);
            $q=$this->db->prepare("SELECT created_at,user_agent,metadata FROM audit_logs WHERE target_type='user' AND target_id=? AND event_type IN ('auth.login_success','auth.google_login_success') ORDER BY id DESC LIMIT 5");$q->execute([(string)$ticket['user_id']]);
            $result['recentSignIns']=array_map(static function(array $row):array{$meta=json_decode((string)$row['metadata'],true)?:[];return ['at'=>$row['created_at'],'client'=>$meta['client']??DeviceContext::fromUserAgent($row['user_agent'])];},$q->fetchAll());
        }else{unset($result['ticket']['client_context']);}
        $result['messages']=(new SupportAttachments($this->db))->forMessages($result['messages'],$userId===null);
        $result['attachmentLimits']=(new SupportConfiguration($this->db))->attachmentLimits();
        return $result;
    }
    public function create(int $userId, array $body, array $uploads=[]): int
    {
        $subject=Sanitizer::cleanText($body['subject'] ?? '',false,180); $text=MessageText::clean($body['body'] ?? '',10000); $category=$body['category'] ?? '';
        if (mb_strlen($subject)<5 || mb_strlen($text)<10 || !in_array($category,self::CATEGORIES,true)) throw new \DomainException('Enter a subject of at least 5 characters, a category and details of at least 10 characters.');
        $attachments=new SupportAttachments($this->db);$staged=$attachments->stage($uploads);
        $this->db->beginTransaction();
        try {
            $context=DeviceContext::capture(is_array($body['clientContext']??null)?$body['clientContext']:[]);
            $q=$this->db->prepare('INSERT INTO support_tickets (user_id,subject,category,client_context) VALUES (?,?,?,?)'); $q->execute([$userId,$subject,$category,json_encode($context,JSON_THROW_ON_ERROR)]); $id=(int)$this->db->lastInsertId();
            $this->db->prepare("INSERT INTO support_messages (ticket_id,author_type,author_id,body) VALUES (?,'user',?,?)")->execute([$id,$userId,$text]);
            $attachments->attach($staged,$id,(int)$this->db->lastInsertId(),$userId);
            (new AuditLogger($this->db))->log('support.ticket_created','ticket',$id,[],'user',$userId);
            (new NotificationService($this->db))->notify($userId,'support','Ticket #'.$id.' received','We received your support request: '.$subject.'. You can follow progress and reply in Support.','/support?ticket='.$id,'ticket-created:'.$id);
            $this->db->commit(); return $id;
        } catch (\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack();$attachments->discard($staged);throw $e; }
    }
    public function update(int $id, ?int $userId, int $actorId, array $body, array $uploads=[]): void
    {
        $attachments=new SupportAttachments($this->db);$staged=[];
        $this->db->beginTransaction();
        try {
            $q=$this->db->prepare('SELECT * FROM support_tickets WHERE id=?'.($userId!==null?' AND user_id=?':'').' FOR UPDATE'); $q->execute($userId!==null?[$id,$userId]:[$id]); $ticket=$q->fetch();
            if (!$ticket) throw new \OutOfBoundsException('Ticket not found.');
            if ((int)($body['version'] ?? -1)!==(int)$ticket['version']) throw new ConcurrentUpdate('This conversation changed. Refresh before sending your update. Your unsent reply is still in the form.');
            if($ticket['status']==='closed')throw new \DomainException($userId===null?'Reopen this request before changing it or adding a reply.':'This request is closed. Open a new support request if you need further help.');
            $text=MessageText::clean($body['body'] ?? '',10000); $note=$userId===null && ($body['internalNote'] ?? false)===true;
            $staged=$attachments->stage($uploads);
            if ($userId!==null && $text==='' && !$staged) throw new \DomainException('Enter a reply or attach a file.');
            $status=$userId!==null?'open':($body['status'] ?? $ticket['status']); $priority=$userId!==null?$ticket['priority']:($body['priority'] ?? $ticket['priority']);
            if (!in_array($status,self::STATUSES,true) || !in_array($priority,['low','normal','high','urgent'],true)) throw new \DomainException('Choose a valid status and priority.');
            $assigned=$userId!==null?$ticket['assigned_admin_id']:(array_key_exists('assignedAdminId',$body)?$body['assignedAdminId']:$ticket['assigned_admin_id']);
            if ($assigned && !in_array((int)$assigned, array_map(static fn(array $a): int => (int)$a['id'], $this->assignees()), true)) throw new \DomainException('Assignee needs active support access.');
            if ($text!==''||$staged) {
                $this->db->prepare('INSERT INTO support_messages (ticket_id,author_type,author_id,internal_note,body) VALUES (?,?,?,?,?)')->execute([$id,$userId===null?'admin':'user',$actorId,(int)$note,$text]);
                $attachments->attach($staged,$id,(int)$this->db->lastInsertId(),(int)$ticket['user_id']);
            }
            $firstReply=$userId===null && !$note && ($text!==''||$staged) && $ticket['first_response_at']===null;
            $resolved=in_array($status,['resolved','closed'],true);
            $resolvedAt=$resolved?($ticket['resolved_at']!==null&&in_array($ticket['status'],['resolved','closed'],true)?$ticket['resolved_at']:gmdate('Y-m-d H:i:s')):null;
            $this->db->prepare('UPDATE support_tickets SET status=?,priority=?,assigned_admin_id=?,first_response_at=COALESCE(first_response_at,?),resolved_at=?,version=version+1,updated_at=UTC_TIMESTAMP() WHERE id=?')
                ->execute([$status,$priority,$assigned?:null,$firstReply?gmdate('Y-m-d H:i:s'):null,$resolvedAt,$id]);
            (new AuditLogger($this->db))->log('support.ticket_changed','ticket',$id,['before'=>['status'=>$ticket['status'],'priority'=>$ticket['priority'],'assignedAdminId'=>$ticket['assigned_admin_id']],'after'=>['status'=>$status,'priority'=>$priority,'assignedAdminId'=>$assigned?:null],'internalNote'=>$note,'hasMessage'=>$text!==''],$userId===null?'admin':'user',$actorId);
            if($userId!==null)(new AdminAlertService($this->db))->publish('support','New reply on request #'.$id,'A user replied to request #'.$id.'. Review it in Support.','support-reply:'.$id.':'.((int)$ticket['version']+1));
            if ($userId===null && ((!$note && $text!=='') || $status!==$ticket['status'])) (new NotificationService($this->db))->notify((int)$ticket['user_id'],'support','Ticket #'.$id.' updated','Your support request "'.$ticket['subject'].'" is now '.str_replace('_',' ',$status).'.'.($text!==''&&!$note?' A support reply is available.':''),'/support?ticket='.$id,'ticket-update:'.$id.':'.((int)$ticket['version']+1));
            $this->db->commit();
        } catch (\Throwable $e) { if($this->db->inTransaction())$this->db->rollBack();$attachments->discard($staged);throw $e; }
    }
    public function reopen(int $id,int $adminId,int $version): void
    {
        $this->db->beginTransaction();
        try{
            $query=$this->db->prepare('SELECT * FROM support_tickets WHERE id=? FOR UPDATE');$query->execute([$id]);$ticket=$query->fetch();
            if(!$ticket)throw new \OutOfBoundsException('Ticket not found.');
            if((int)$ticket['version']!==$version)throw new ConcurrentUpdate('This request changed. Refresh before reopening it.');
            if($ticket['status']!=='closed')throw new \DomainException('Only closed requests need to be reopened.');
            $this->db->prepare("UPDATE support_tickets SET status='open',resolved_at=NULL,version=version+1,updated_at=UTC_TIMESTAMP() WHERE id=?")->execute([$id]);
            (new AuditLogger($this->db))->log('support.ticket_reopened','ticket',$id,['previousStatus'=>'closed'],'admin',$adminId);
            (new NotificationService($this->db))->notify((int)$ticket['user_id'],'support','Ticket #'.$id.' reopened','The support team reopened your request. You can reply in Support.','/support?ticket='.$id,'ticket-reopened:'.$id.':'.($version+1));
            $this->db->commit();
        }catch(\Throwable $error){if($this->db->inTransaction())$this->db->rollBack();throw $error;}
    }
    /** Active administrators who can change support requests, from their role and individual permissions. */
    public function assignees(): array
    {
        $rows=$this->db->query("SELECT a.id,a.first_name,a.last_name,a.role,a.role_id FROM admins a WHERE a.status='active' AND (a.is_bootstrap=0 OR EXISTS(SELECT 1 FROM app_settings s WHERE s.setting_key='bootstrap_admin_enabled' AND s.setting_value='1')) ORDER BY a.first_name,a.last_name")->fetchAll();
        $access=new AdminAccess($this->db);
        return array_values(array_map(static fn(array $a): array => ['id'=>(int)$a['id'],'first_name'=>$a['first_name'],'last_name'=>$a['last_name']],
            array_filter($rows, static fn(array $a): bool => in_array('support.manage', $access->capabilities($a), true))));
    }
}
