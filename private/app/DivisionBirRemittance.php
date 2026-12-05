<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/FinancialCutoff.php';
/** Documentary BIR settlement evidence only. The school receipt, journal,
 * fund and bank ledgers remain authoritative and are NEVER posted here.
 * One immutable header and one component marker per exact paid component.
 * The Division organization mutex serializes writers; original DV locks
 * and a global marker lookup prevent cross-Division duplicate attribution. */
final class DivisionBirRemittance {
    const HEADER='BIR_SETTLEMENT_EVIDENCE_V1';
    const LINE='BIR_COMPONENT_SETTLED_V1';
    public function __construct(private PDO $db,private array $user) {}
    public function office(int $id,bool $write=false):array {
        scope($this->db,$this->user,$id);
        $o=one($this->db,'SELECT id,name,kind,parent_division_id,active FROM organizations WHERE id=?',[$id]);
        $role=$this->user['role']??'';
        demand($o && (int)$o['active']===1 && in_array($o['kind'],['SCHOOL','DIVISION'],true) && ($role===$o['kind']||$role==='SUPER_ADMIN'),'Select your authorized office',403);
        if($write)demand($o['kind']==='DIVISION' && $role==='DIVISION','Only the owning Division account may record BIR settlement evidence',403);
        return $o;
    }
    public static function dateValue(string $d):string {
        demand(FinancialClosePolicy::day($d)&&preg_match('/^20\d{2}-/D',$d)===1,'Invalid calendar date');return $d;
    }
    public static function period(string $p):string {
        demand(preg_match('/^20\d{2}-(?:0[1-9]|1[0-2]|Q[1-4])$/D',$p)===1,'Enter the verified BIR return period (YYYY-MM or YYYY-Q1 to Q4)');return $p;
    }
    public static function family(string $atc):string {
        // Limited supported families from the existing supplier withholding register.
        // This is NOT an authoritative statutory ATC-to-return mapping.
        return preg_match('/^W[IC][0-9A-Z]+$/D',$atc)?'EWT':(preg_match('/^WV[0-9A-Z]+$/D',$atc)?'VAT':'REVIEW');
    }
    public static function funding(array $r):string {
        if($r['office_kind']==='DIVISION')return 'DIVISION_OWN';
        if($r['disposition']==='SCHOOL_UTILIZATION')return 'SCHOOL_UTILIZATION';
        if((int)($r['transfer_id']??0)>0)return 'SCHOOL_TRANSFER';
        return 'SCHOOL_REMIT_UNVERIFIED';
    }
    /** The component fund is a retained-tax allocation pointer, not the
     * original DV fund. Domain::createDV stores NULL for REMIT. Keep strict
     * retained-tax lineage, and reject conflicting explicit pointers. The
     * caller must resolve the DV fund within the DV's owning office. */
    public static function sourceFundMatches(array $r):bool {
        $fund=(int)($r['fund_id']??0);
        if($fund<=0 || !array_key_exists('component_fund',$r) || !isset($r['fund_name']))return false;
        $component=$r['component_fund'];
        if($component===null)return ($r['disposition']??'')==='REMIT';
        return (is_int($component)||is_string($component)&&ctype_digit($component)) && (int)$component===$fund;
    }
    public static function readiness(array $r):string {
        if(!empty($r['marker_id']))return 'SETTLEMENT_RECORDED';
        if(($r['status']??'')!=='FINALIZED'||moneyCents($r['amount'])<=0|| !self::sourceFundMatches($r))return 'SOURCE_REVIEW';
        if(self::family($r['atc_code'])==='REVIEW')return 'ATC_REVIEW';
        if(!in_array($r['check_status'],['RELEASED','CLEARED'],true)||empty($r['released_on'])||!FinancialClosePolicy::day((string)$r['released_on']))return 'SOURCE_PAYMENT_REVIEW';
        $funding=self::funding($r);
        if($funding==='SCHOOL_UTILIZATION')return ($r['notice_verified']??false)===true && in_array($r['tax_state'],['PENDING','CONFIRMED_CREDIT'],true) && ($r['tax_amount_matches']??false)===true?'READY':'NOTICE_OR_POLICY_REVIEW';
        if($funding==='SCHOOL_TRANSFER')return ($r['transfer_verified']??false)===true?'READY':'RECEIPT_OR_JEV_REVIEW';
        if($funding==='DIVISION_OWN')return $r['disposition']==='REMIT' && $r['tax_state']==='PENDING' && ($r['tax_amount_matches']??false)===true?'READY':'OWN_TAX_HISTORY_REVIEW';
        return 'DIRECT_OR_UNTRANSFERRED_REVIEW';
    }
    private function evidence(array $r,int $division):array {
        $r['notice_verified']=false;$r['transfer_verified']=false;
        $r['tax_amount_matches']=$r['tax_amount']!==null && moneyCents($r['tax_amount'])===moneyCents($r['amount']);
        $snap=$r['snapshot_json']?json_decode($r['snapshot_json'],true,64,JSON_THROW_ON_ERROR):[];
        $identity=$snap['payee_document_identity']??[];
        $r['payee_name']=(string)($identity['name']??$r['payee']);$r['tin']=(string)($identity['tin']??'');
        $r['identity_review']=$r['tin']===''||($identity['review_required']??true)!==false;
        if(self::funding($r)==='SCHOOL_UTILIZATION' && $division>0){
            $notices=q($this->db,"SELECT id,details FROM audit_events WHERE organization_id=? AND event_type='SCHOOL_RETAINED_TAX_NOTICE' AND entity_type='DV' AND entity_id=? LIMIT 2",[$r['office_id'],$r['dv_id']])->fetchAll();
            if(count($notices)===1){$n=$notices[0];$d=json_decode($n['details'],true,32,JSON_THROW_ON_ERROR);$policy=$snap['withholding_policy']??[];
                $matches=array_values(array_filter($d['components']??[],static fn($x)=>(int)($x['component_id']??0)===(int)$r['id']));
                $ack=one($this->db,"SELECT COUNT(*) n FROM audit_events WHERE organization_id=? AND event_type='DIVISION_RETAINED_TAX_ACKNOWLEDGED' AND entity_type='TAX_NOTICE' AND entity_id=?",[$division,$n['id']]);
                $r['notice_verified']=(int)$ack['n']===1 && (int)($d['division_id']??0)===$division && (int)($d['dv_id']??0)===(int)$r['dv_id'] && (int)($d['fund_id']??0)===(int)$r['fund_id'] && ($policy['mode']??'')==='DIVISION_SETTLES_UTILIZABLE' && (int)($policy['version_id']??0)>0 && (int)($d['policy_version_id']??0)===(int)$policy['version_id'] && count($matches)===1 && ($matches[0]['atc_code']??'')===$r['atc_code'] && moneyCents($matches[0]['amount'])===moneyCents($r['amount']);
            }
        }
        if(self::funding($r)==='SCHOOL_TRANSFER'){
            $r['transfer_verified']=($snap['withholding_policy']['mode']??'')==='REMIT_TO_DIVISION' && $r['transfer_status']==='RECONCILED' && (int)$r['transfer_division']===$division && (int)$r['transfer_school']===(int)$r['office_id'] && (int)$r['transfer_fund']===(int)$r['fund_id'] && $r['transfer_dv_status']==='FINALIZED' && trim((string)$r['receipt_reference'])!=='' && trim((string)$r['jev_reference'])!=='' && $r['tax_state']==='REMITTED' && $r['tax_amount_matches'] && !empty($r['received_at']) && $r['tax_reference']===$r['receipt_reference'] && moneyCents($r['transfer_amount'])===moneyCents($r['amount']);
        }
        $r['funding']=self::funding($r);$r['readiness']=self::readiness($r);
        if($r['marker_id']){
            $m=json_decode($r['marker_details'],true,32,JSON_THROW_ON_ERROR);
            demand((int)($m['component_id']??0)===(int)$r['id'] && (int)($m['school_id']??0)===(int)$r['office_id'] && ($m['atc']??'')===$r['atc_code'] && (int)($m['cents']??-1)===moneyCents($r['amount']),'Existing BIR evidence differs from original tax; review required',409);
            $header=one($this->db,'SELECT id,details FROM audit_events WHERE id=? AND event_type=? AND entity_type=? AND organization_id=?',[(int)$m['batch_id'],self::HEADER,'BIR_EVIDENCE',(int)$r['marker_org']]);
            demand($header!==null,'BIR settlement header missing; review required',409);
            $h=json_decode($header['details'],true,32,JSON_THROW_ON_ERROR);demand(($h['reference']??null)===($m['reference']??null)&&($h['date']??null)===($m['date']??null)&&($h['period']??null)===($m['period']??null),'BIR evidence header differs from component; review required',409);
            $r['settlement']=['batch_id'=>(int)$m['batch_id'],'period'=>(string)$m['period'],'date'=>(string)$m['date'],'reference'=>(string)$m['reference']];
            if(($this->user['role']??'')==='DIVISION'&&(int)$r['marker_org']!==$division)$r['settlement']=['batch_id'=>null,'period'=>'Prior Division','date'=>'','reference'=>'Evidence held by original office'];
            // No other schools' batch totals are returned on a school workspace.
        }else $r['settlement']=null;
        unset($r['snapshot_json'],$r['marker_details']);return $r;
    }
    public function rows(int $org,string $from,string $to):array {
        $o=$this->office($org);self::dateValue($from);self::dateValue($to);demand($from<=$to && (new DateTimeImmutable($from))->diff(new DateTimeImmutable($to))->days<=366,'Select a date range of at most 367 days');
        $division=$o['kind']==='DIVISION'?$org:(int)$o['parent_division_id'];
        $where=$o['kind']==='DIVISION'?"(v.organization_id=? OR (o.kind='SCHOOL' AND o.parent_division_id=?))":"v.organization_id=?";
        $args=$o['kind']==='DIVISION'?[$org,$org]:[$org];$args[]=$from;$args[]=$to;
        $rows=q($this->db,"SELECT w.id,w.dv_id,w.atc_code,w.tax_base,w.amount,w.disposition,w.fund_id component_fund,
            rv.rate,v.fund_id,v.status,v.document_date,v.display_number,v.payee,v.organization_id office_id,o.name office_name,o.kind office_kind,f.name fund_name,f.source_code,
            (SELECT c.status FROM checks c WHERE c.dv_id=v.id AND c.organization_id=v.organization_id ORDER BY c.id DESC LIMIT 1) check_status,
            (SELECT DATE(MIN(pe.created_at)) FROM payment_events pe WHERE pe.event_type='RELEASED' AND pe.check_id=(SELECT c.id FROM checks c WHERE c.dv_id=v.id AND c.organization_id=v.organization_id ORDER BY c.id DESC LIMIT 1)) released_on,
            (SELECT e.state FROM tax_disposition_events e WHERE e.component_id=w.id ORDER BY e.id DESC LIMIT 1) tax_state,
            (SELECT e.amount FROM tax_disposition_events e WHERE e.component_id=w.id ORDER BY e.id DESC LIMIT 1) tax_amount,
            (SELECT e.evidence_reference FROM tax_disposition_events e WHERE e.component_id=w.id ORDER BY e.id DESC LIMIT 1) tax_reference,
            (SELECT s.snapshot_json FROM document_versions s WHERE s.organization_id=v.organization_id AND s.doc_type='DV' AND s.entity_id=v.id ORDER BY s.version_no,s.id LIMIT 1) snapshot_json,
            t.id transfer_id,t.status transfer_status,t.division_id transfer_division,t.organization_id transfer_school,t.fund_id transfer_fund,t.receipt_reference,t.jev_reference,t.received_at,tc.amount transfer_amount,tv.status transfer_dv_status,
            a.id marker_id,a.organization_id marker_org,a.details marker_details
            FROM withholding_components w JOIN disbursement_vouchers v ON v.id=w.dv_id JOIN organizations o ON o.id=v.organization_id
            JOIN funds f ON f.id=v.fund_id AND f.organization_id=v.organization_id JOIN tax_rate_versions rv ON rv.id=w.rate_version_id AND rv.atc_code=w.atc_code
            LEFT JOIN (school_tax_transfer_components tc JOIN school_tax_transfers t ON t.id=tc.transfer_id AND t.status<>'CANCELLED') ON tc.component_id=w.id
            LEFT JOIN disbursement_vouchers tv ON tv.id=t.dv_id AND tv.organization_id=t.organization_id
            LEFT JOIN audit_events a ON a.event_type='".self::LINE."' AND a.entity_type='BIR_COMPONENT' AND a.entity_id=w.id
            WHERE $where AND v.status='FINALIZED' AND v.document_date>=? AND v.document_date<=? ORDER BY v.document_date,v.id,w.id LIMIT 1501",$args)->fetchAll();
        demand(count($rows)<=1500,'More than 1,500 tax components; narrow the date range',409);
        $seen=[];$out=[];foreach($rows as $r){demand(!isset($seen[$r['id']]),'Conflicting transfer or settlement evidence; review required',409);$seen[$r['id']]=true;$out[]=$this->evidence($r,$division);}return $out;
    }
    public static function fingerprint(array $r):string {
        return hash('sha256',json_encode([(int)$r['id'],(int)$r['dv_id'],(int)$r['office_id'],(int)$r['fund_id'],$r['document_date'],$r['atc_code'],moneyCents($r['amount']),$r['tax_base']??null,$r['rate']??null,$r['payee_name']??null,$r['tin']??null,$r['tax_state']??null,$r['funding'],$r['readiness'],$r['released_on']??null,$r['received_at']??null,$r['receipt_reference']??null,$r['jev_reference']??null],JSON_THROW_ON_ERROR));
    }
    public static function plan(array $rows,array $choices,string $family,string $paid):array {
        demand(in_array($family,['EWT','VAT'],true),'Select one supported tax family');demand(count($choices)>0&&count($choices)<=500,'Select 1–500 whole tax components');
        $by=[];foreach($rows as $r)$by[(int)$r['id']]=$r;$seen=[];$lines=[];$totals=[];$sum=0;
        foreach($choices as $c){demand(is_string($c)&&preg_match('/^([1-9]\d*):([a-f0-9]{64})$/D',$c,$m)===1,'Invalid component selection');$id=(int)$m[1];$r=$by[$id]??null;
            demand($r!==null&&!isset($seen[$id])&&$r['readiness']==='READY'&&self::family($r['atc_code'])===$family&&hash_equals(self::fingerprint($r),$m[2]),'Selected component is duplicate, changed, ineligible or outside this tax family',409);
            $seen[$id]=true;$cents=moneyCents($r['amount']);$sum+=$cents;$totals[$r['funding']]=($totals[$r['funding']]??0)+$cents;
            $lines[]=['component_id'=>$id,'dv_id'=>(int)$r['dv_id'],'school_id'=>(int)$r['office_id'],'fund_id'=>(int)$r['fund_id'],'atc'=>$r['atc_code'],'cents'=>$cents,'funding'=>$r['funding'],'earliest_date'=>max($r['document_date'],(string)($r['released_on']??''),substr((string)($r['received_at']??''),0,10))];
        }
        demand($sum===moneyCents($paid),'Actual settlement amount must equal selected original withholding amounts',409);return ['lines'=>$lines,'total_cents'=>$sum,'funding_totals'=>$totals];
    }
    public function record(int $org,array $d):int {
        $this->office($org,true);$from=self::dateValue((string)($d['from']??''));$to=self::dateValue((string)($d['to']??''));$period=self::period((string)($d['period']??''));$date=self::dateValue((string)($d['remitted_at']??''));demand($date<=date('Y-m-d'),'Actual settlement date cannot be in the future');
        foreach(['reference','filing_reference','authority','agent','method','paid'] as $key)demand(is_string($d[$key]??null)&&!preg_match('/[\x00-\x1f]/',$d[$key]),'Invalid evidence field: '.$key);
        $reference=requiredString($d,'reference',150);$filing=requiredString($d,'filing_reference',150);$authority=requiredString($d,'authority',255);$agent=requiredString($d,'agent',150);$method=requiredString($d,'method',40);demand(in_array($method,['TRA','AUTHORIZED_PAYMENT','OTHER_VERIFIED'],true),'Invalid settlement method');
        demand(($d['verified']??'')==='1','Confirm actual BIR payment/TRA, tax period, agent, funding authority, and previous external settlements were reviewed');
        $choices=$d['components']??[];demand(is_array($choices),'Invalid component selection');
        $this->db->exec('SET TRANSACTION ISOLATION LEVEL READ COMMITTED');$this->db->beginTransaction();
        try{FinancialCutoff::markCoordinated($this->db);FinancialCutoff::beginWriter($this->db,$this->user,'tax.bir.evidence',['organization_id'=>$org,'remitted_at'=>$date]);$this->office($org,true);
            $plan=self::plan($this->rows($org,$from,$to),$choices,(string)($d['family']??''),(string)($d['paid']??''));
            $dvIds=array_unique(array_column($plan['lines'],'dv_id'));sort($dvIds,SORT_NUMERIC);
            foreach($dvIds as $id)demand(one($this->db,"SELECT id FROM disbursement_vouchers WHERE id=? AND status='FINALIZED' FOR UPDATE",[$id])!==null,'Source DV changed',409);
            $plan=self::plan($this->rows($org,$from,$to),$choices,(string)$d['family'],(string)$d['paid']);
            foreach($plan['lines'] as $line){demand($date>=$line['earliest_date'],'Settlement date precedes original release or Division receipt',409);demand(one($this->db,'SELECT id FROM audit_events WHERE event_type=? AND entity_type=? AND entity_id=? LIMIT 1',[self::LINE,'BIR_COMPONENT',$line['component_id']])===null,'Component already has BIR settlement evidence',409);}
            demand(one($this->db,"SELECT id FROM audit_events WHERE organization_id=? AND event_type=? AND JSON_UNQUOTE(JSON_EXTRACT(details,'$.reference'))=? LIMIT 1",[$org,self::HEADER,$reference])===null,'This BIR settlement reference is already recorded; review the original batch',409);
            $header=['period'=>$period,'date'=>$date,'reference'=>$reference,'filing_reference'=>$filing,'authority'=>$authority,'agent'=>$agent,'method'=>$method,'family'=>$d['family'],'source_from'=>$from,'source_to'=>$to,'total_cents'=>$plan['total_cents'],'funding_totals'=>$plan['funding_totals'],'component_count'=>count($plan['lines']),'no_financial_posting'=>true];
            q($this->db,'INSERT INTO audit_events(organization_id,actor_id,event_type,entity_type,entity_id,details) VALUES (?,?,?,?,?,?)',[$org,$this->user['id'],self::HEADER,'BIR_EVIDENCE',$org,json_encode($header,JSON_THROW_ON_ERROR)]);$batch=(int)$this->db->lastInsertId();
            foreach($plan['lines'] as $line){$details=$line+['batch_id'=>$batch,'period'=>$period,'date'=>$date,'reference'=>$reference];q($this->db,'INSERT INTO audit_events(organization_id,actor_id,event_type,entity_type,entity_id,details) VALUES (?,?,?,?,?,?)',[$org,$this->user['id'],self::LINE,'BIR_COMPONENT',$line['component_id'],json_encode($details,JSON_THROW_ON_ERROR)]);}
            $this->db->commit();return $batch;
        }catch(Throwable $e){if($this->db->inTransaction())$this->db->rollBack();throw $e;}finally{FinancialCutoff::unmarkCoordinated($this->db);}
    }
    /** Existing authorized reports supply the original component rows. Do not
     * use this projection to authorize a payment or infer an unpaid tax. */
    public static function reportEvidence(PDO $db,array $sources,int $division=0):array {
        $by=[];foreach($sources as $r){$id=(int)$r['id'];demand($id>0&&!isset($by[$id]),'Conflicting tax source rows',409);$by[$id]=$r;}
        $out=[];
        foreach(array_chunk(array_keys($by),500) as $ids){$marks=implode(',',array_fill(0,count($ids),'?'));
            $records=q($db,"SELECT a.entity_id,a.organization_id,a.details,h.details header_details
                FROM audit_events a LEFT JOIN audit_events h ON h.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(a.details,'$.batch_id')) AS UNSIGNED)
                    AND h.organization_id=a.organization_id AND h.event_type='".self::HEADER."' AND h.entity_type='BIR_EVIDENCE'
                WHERE a.event_type='".self::LINE."' AND a.entity_type='BIR_COMPONENT' AND a.entity_id IN ($marks)",$ids)->fetchAll();
            foreach($records as $e){$id=(int)$e['entity_id'];$r=$by[$id];$m=json_decode($e['details'],true,32,JSON_THROW_ON_ERROR);$h=$e['header_details']?json_decode($e['header_details'],true,32,JSON_THROW_ON_ERROR):null;
                demand(!isset($out[$id])&&$h!==null&&(int)($m['component_id']??0)===$id&&(int)($m['dv_id']??0)===(int)$r['dv_id']&&(int)($m['school_id']??0)===(int)$r['office_id']&&($m['atc']??'')===$r['atc_code']&&(int)($m['cents']??-1)===moneyCents($r['amount'])&&($h['reference']??null)===($m['reference']??null)&&($h['date']??null)===($m['date']??null)&&($h['period']??null)===($m['period']??null),'BIR evidence differs from original component; review required',409);
                $out[$id]=$division>0&&(int)$e['organization_id']!==$division?'Evidence recorded by prior Division':('BIR evidence recorded · '.$m['period'].' · '.$m['date'].' · '.$m['reference']);
            }
        }
        return $out;
    }
    public function history(int $org):array {
        $o=$this->office($org);if($o['kind']!=='DIVISION')return [];
        $rows=q($this->db,'SELECT id,created_at,details FROM audit_events WHERE organization_id=? AND event_type=? AND entity_type=? ORDER BY id DESC LIMIT 100',[$org,self::HEADER,'BIR_EVIDENCE'])->fetchAll();
        return array_map(static fn($r)=>['id'=>(int)$r['id'],'created_at'=>$r['created_at']]+json_decode($r['details'],true,32,JSON_THROW_ON_ERROR),$rows);
    }
}
