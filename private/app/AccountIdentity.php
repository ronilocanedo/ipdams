<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';

/** Identity is independent of membership, appointment and privilege. */
final class AccountIdentity {
    public function __construct(private PDO $db,private array $actor) {}
    public static function available(PDO $db): bool {
        return (int)one($db,"SELECT COUNT(*) n FROM information_schema.columns WHERE table_schema=DATABASE() AND table_name='users' AND column_name IN ('username','identity_version')")['n']===2
            && one($db,"SELECT 1 FROM information_schema.tables WHERE table_schema=DATABASE() AND table_name='account_employee_links'")!==null;
    }
    public static function username(mixed $raw): string {
        demand(is_string($raw),'Enter a username',422);
        $name=strtolower(trim($raw));
        demand((bool)preg_match('/^[a-z0-9][a-z0-9._-]{2,63}$/D',$name),'Username must contain 3–64 ASCII letters, digits, dots, underscores or hyphens; start with a letter or digit',422);
        return $name;
    }
    public static function login(PDO $db,string $identifier): ?array {
        $identifier=strtolower(trim($identifier));
        $rows=self::available($db)
            ? q($db,'SELECT * FROM users WHERE LOWER(email)=? OR username=? LIMIT 2',[$identifier,$identifier])->fetchAll()
            : q($db,'SELECT * FROM users WHERE LOWER(email)=? LIMIT 2',[$identifier])->fetchAll();
        // Legacy ambiguous identifiers never select an arbitrary account.
        return count($rows)===1?$rows[0]:null;
    }
    private function ready(): void { demand(self::available($this->db),'Identity migration has not been reviewed and applied',409); }
    public static function requireOfficial(PDO $db,int $employee): void {
        demand(self::available($db),'Link the official to an account after the identity migration is reviewed',409);
        // Inactive accounts are valid documentary identities, with no login access.
        demand(one($db,'SELECT l.user_id FROM account_employee_links l JOIN users u ON u.id=l.user_id WHERE l.employee_id=?',[$employee])!==null,
            'Link Required: explicitly link this employee to an account before making a new appointment',409);
    }
    /** Scoped diagnostic only. Never infer or rewrite a person from a saved name. */
    public static function review(PDO $db,int $org): array {
        if(!self::available($db))return [['source'=>'Identity schema','version_id'=>0,'employee_id'=>null,'issue'=>'Reviewed identity migration required']];
        $issues=[];
        $check=function(string $source,int $version,mixed $eid,int $uid=0)use($db,&$issues):void{
            if(!$eid)return;
            $link=one($db,'SELECT user_id FROM account_employee_links WHERE employee_id=?',[(int)$eid]);
            if(!$link||($uid&&(int)$link['user_id']!==$uid))$issues[]=['source'=>$source,'version_id'=>$version,'employee_id'=>(int)$eid,'issue'=>$link?'Conflicting explicit account binding':'Link Required'];
        };
        $keys=['ORG_OFFICE_HEAD_V1','ORG_SUPPLY_PROPERTY_CUSTODIAN_V1','DV_SECTION_SIGNATORIES_V1','SCHOOL_DIVISION_MOOE_POSTING_OFFICER_V1','travel_activity_request_signatories','PROPERTY_RECEIVING_LOGIN_V1'];
        $marks=implode(',',array_fill(0,count($keys),'?'));
        $rows=q($db,"SELECT c.id,c.config_key,c.config_json FROM configuration_versions c WHERE c.organization_id=? AND (c.config_key IN ($marks) OR c.config_key LIKE 'MOOE_VIEWER_USER_V1_%') AND NOT EXISTS(SELECT 1 FROM configuration_versions n WHERE n.organization_id=c.organization_id AND n.config_key=c.config_key AND n.id>c.id) ORDER BY c.id LIMIT 501",[$org,...$keys])->fetchAll();
        foreach(array_slice($rows,0,500) as $row){
            $value=json_decode($row['config_json'],true);$source=$row['config_key'];$version=(int)$row['id'];
            $walk=function(mixed $v)use(&$walk,$check,&$issues,$source,$version):void{
                if(!is_array($v))return;
                foreach(['employee_id','part_a','part_c','part_d'] as $key)if(isset($v[$key]))$check($source,$version,$v[$key],$key==='employee_id'?(int)($v['user_id']??0):0);
                if((isset($v['name'])||isset($v['full_name']))&&empty($v['employee_id']))$issues[]=['source'=>$source,'version_id'=>$version,'employee_id'=>null,'issue'=>'Saved name without explicit employee identity; manual review'];
                foreach($v as $child)if(is_array($child))$walk($child);
            };$walk($value);
        }
        foreach(q($db,"SELECT t.id,m.employee_id FROM bac_terms t JOIN bac_members m ON m.term_id=t.id WHERE t.organization_id=? AND t.starts<=CURRENT_DATE AND (t.ends IS NULL OR t.ends>CURRENT_DATE)",[$org])->fetchAll() as $member)$check('BAC membership',(int)$member['id'],$member['employee_id']);
        if(count($rows)>500)$issues[]=['source'=>'Review capacity','version_id'=>0,'employee_id'=>null,'issue'=>'More than 500 configuration keys; technical review required'];
        return $issues;
    }
    private function actor(): array {
        $a=one($this->db,'SELECT id,role,active,identity_version,password_hash FROM users WHERE id=? FOR UPDATE',[(int)$this->actor['id']]);
        demand($a!==null&&(int)$a['active']===1&&in_array($a['role'],['SUPER_ADMIN','DIVISION'],true),'Account administration not permitted',403);
        demand($a['role']===$this->actor['role'],'Administrator role changed; sign in again',403);
        if(isset($this->actor['identity_version']))demand((int)$a['identity_version']===(int)$this->actor['identity_version'],'Administrator identity changed; sign in again',401);
        if(isset($_SESSION['credential_stamp']))demand(hash_equals(ipdamsCredentialStamp($a['password_hash']),$_SESSION['credential_stamp']),'Administrator credentials changed; sign in again',401);
        unset($a['password_hash']);
        return $a;
    }
    public function validateActor(): void { $this->ready();$this->actor(); }
    private function authorize(array $actor,int $org,int $uid=0): array {
        $o=one($this->db,'SELECT id,kind,active,parent_division_id FROM organizations WHERE id=? FOR UPDATE',[$org]);
        demand($o!==null&&(int)$o['active']===1,'Active organization required',403);
        if($actor['role']==='DIVISION'){
            demand($o['kind']==='SCHOOL'&&one($this->db,"SELECT 1 FROM user_organization_scopes s JOIN organizations d ON d.id=s.organization_id WHERE s.user_id=? AND d.id=? AND d.kind='DIVISION' AND d.active=1",[$actor['id'],$o['parent_division_id']])!==null,'School outside your Division',403);
        }
        if($uid){
            $member=one($this->db,'SELECT 1 FROM user_organization_scopes WHERE user_id=? AND organization_id=?',[$uid,$org])!==null;
            if(!$member&&$actor['role']==='SUPER_ADMIN'){
                // Legacy reviewers have policy bindings, deliberately no administrator membership.
                $member=one($this->db,"SELECT 1 FROM configuration_versions c JOIN users u ON u.id=? AND u.role='VIEWER' WHERE c.organization_id=? AND c.config_key=CONCAT('MOOE_VIEWER_USER_V1_',u.id) AND JSON_UNQUOTE(JSON_EXTRACT(c.config_json,'$.user_id'))=CAST(u.id AS CHAR)",[$uid,$org])!==null;
            }
            demand($member,'Account does not belong to this organization',403);
            if($actor['role']==='DIVISION')demand(one($this->db,"SELECT 1 FROM user_organization_scopes s JOIN organizations o ON o.id=s.organization_id WHERE s.user_id=? AND (o.kind<>'SCHOOL' OR o.parent_division_id IS NULL OR o.parent_division_id<>?) LIMIT 1",[$uid,$o['parent_division_id']])===null,'Shared account requires Super Administrator review',403);
        }
        return $o;
    }
    private function audit(int $org,int $uid,string $event,array $before,array $after,string $reason): void {
        q($this->db,'INSERT INTO audit_events(organization_id,actor_id,event_type,entity_type,entity_id,details) VALUES (?,?,?,?,?,?)',
            [$org,$this->actor['id'],$event,'USER',$uid,json_encode(['before'=>$before,'after'=>$after,'reason'=>$reason],JSON_THROW_ON_ERROR)]);
    }
    /** Lock employee first to serialize duplicate personal-account provisioning. */
    public function employee(int $org,int $eid,int $uid=0): array {
        $this->ready();
        $person=one($this->db,'SELECT id,full_name FROM employees WHERE id=? FOR UPDATE',[$eid]);
        $assignment=one($this->db,'SELECT effective_from,effective_to FROM employee_assignments WHERE employee_id=? AND organization_id=? ORDER BY id DESC LIMIT 1',[$eid,$org]);
        $today=date('Y-m-d');
        demand($person!==null&&$assignment!==null&&$assignment['effective_from']<=$today&&($assignment['effective_to']===null||$assignment['effective_to']>$today),'Choose an active employee in the target organization',422);
        $link=one($this->db,'SELECT user_id FROM account_employee_links WHERE employee_id=?',[$eid]);
        demand($link===null||(int)$link['user_id']===$uid,'Employee already linked to an account',409);
        // Preserve explicit legacy bindings, including historical versions. Conflicts need review.
        $legacy=q($this->db,"SELECT config_json FROM configuration_versions WHERE config_key='PROPERTY_RECEIVING_LOGIN_V1' OR config_key LIKE 'MOOE_VIEWER_USER_V1_%'")->fetchAll();
        foreach($legacy as $row){
            $v=json_decode($row['config_json'],true,32,JSON_THROW_ON_ERROR);
            $oldEmployee=(int)($v['employee_id']??0);$oldUser=(int)($v['user_id']??0);
            demand(!($oldEmployee===$eid&&$oldUser!==$uid)||$oldUser===0,'Employee has an existing official account binding; reconcile it first',409);
            if($uid)demand($oldUser!==$uid||$oldEmployee===$eid||$oldEmployee===0,'Account has a different historical employee binding',409);
        }
        return $person;
    }
    public function link(int $org,int $uid,int $eid,string $reason): void {
        $this->employee($org,$eid,$uid);
        $old=one($this->db,'SELECT employee_id FROM account_employee_links WHERE user_id=?',[$uid]);
        demand($old===null||(int)$old['employee_id']===$eid,'Existing identity links cannot be reassigned',409);
        if($old)return;
        q($this->db,'INSERT INTO account_employee_links(user_id,employee_id,organization_id,linked_by) VALUES (?,?,?,?)',[$uid,$eid,$org,$this->actor['id']]);
        $this->audit($org,$uid,'ACCOUNT_EMPLOYEE_LINKED',[],['employee_id'=>$eid],$reason);
    }
    public function edit(array $d): array {
        $this->ready();$org=idOf($d,'organization_id');$uid=idOf($d,'target_user_id');
        $action=requiredString($d,'action',20);$reason=requiredString($d,'reason',500);
        demand(in_array($action,['LINK','EDIT','DEACTIVATE'],true),'Unsupported account action');
        $outer=$this->db->inTransaction();if(!$outer)$this->db->beginTransaction();
        try{
            $actor=$this->actor();$this->authorize($actor,$org,$uid);
            $u=one($this->db,'SELECT id,role,active,email,username,identity_version FROM users WHERE id=? FOR UPDATE',[$uid]);
            demand($u!==null&&$uid!==(int)$actor['id']&&in_array($u['role'],['SCHOOL','DIVISION','VIEWER'],true),'This account cannot be changed here',403);
            demand($actor['role']==='SUPER_ADMIN'||$u['role']==='SCHOOL','Division can manage School accounts only',403);
            demand(is_int($d['expected_version']??null)&&$d['expected_version']===(int)$u['identity_version'],'Account changed. Refresh before saving',409);
            $after=$u;
            if($action==='LINK')$this->link($org,$uid,idOf($d,'employee_id'),$reason);
            elseif($action==='EDIT'){
                $username=self::username($d['username']??null);$email=strtolower(requiredString($d,'email',190));
                demand(filter_var($email,FILTER_VALIDATE_EMAIL)!==false,'Invalid email address');
                demand(one($this->db,'SELECT id FROM users WHERE id<>? AND (LOWER(email) IN (?,?) OR username IN (?,?)) LIMIT 1',[$uid,$username,$email,$username,$email])===null,'Login identifier already registered',409);
                q($this->db,'UPDATE users SET username=?,email=? WHERE id=?',[$username,$email,$uid]);
                $after['username']=$username;$after['email']=$email;
            }else{
                // Lock all active administrators of each membership before testing coverage.
                $scopes=q($this->db,'SELECT organization_id FROM user_organization_scopes WHERE user_id=? ORDER BY organization_id',[$uid])->fetchAll();
                foreach($scopes as $s){
                    $admins=q($this->db,"SELECT u.id FROM users u JOIN user_organization_scopes s ON s.user_id=u.id WHERE s.organization_id=? AND u.active=1 AND u.role IN ('SCHOOL','DIVISION') ORDER BY u.id FOR UPDATE",[$s['organization_id']])->fetchAll();
                    demand(count(array_filter($admins,fn($a)=>(int)$a['id']!==$uid))>0,'Cannot deactivate the last administrator of an organization',409);
                }
                q($this->db,'UPDATE users SET active=0 WHERE id=?',[$uid]);$after['active']=0;
            }
            q($this->db,'UPDATE users SET identity_version=identity_version+1 WHERE id=?',[$uid]);
            $after['identity_version']=(int)$u['identity_version']+1;
            $this->audit($org,$uid,'ACCOUNT_'.$action,$u,$after,$reason);
            if(!$outer)$this->db->commit();return ['id'=>$uid,'changed'=>true];
        }catch(Throwable $e){if(!$outer&&$this->db->inTransaction())$this->db->rollBack();throw $e;}
    }
}
