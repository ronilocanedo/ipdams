<?php
declare(strict_types=1);
require_once __DIR__.'/bootstrap.php';
require_once __DIR__.'/DivisionBirRemittance.php';
/** Read-only, restatable DV-date workpaper. Not a statutory return or GL. */
final class DivisionTaxReconciliation {
    const LIMIT=20000;
    const METRICS=['opening','generated','settled','closing','receipts','received_pending_jev','received_reconciled','no_receipt','review'];
    public function __construct(private PDO $db, private array $user) {}
    public static function bounds(string $month, ?string $today=null):array {
        $today??=date('Y-m-d');
        demand(preg_match('/^20\d{2}-(0[1-9]|1[0-2])$/D',$month)===1,'Select a valid month',422);
        $start=$month.'-01';demand($start<=$today,'Future periods are not available',422);
        return [$start,min(date('Y-m-t',strtotime($start)),$today)];
    }
    private static function day(mixed $v):string {
        $d=substr((string)$v,0,10);
        demand(preg_match('/^20\d{2}-\d{2}-\d{2}$/D',$d)===1 && checkdate((int)substr($d,5,2),(int)substr($d,8,2),(int)substr($d,0,4)),'Invalid evidence date; review required',409);return $d;
    }
    public static function blank():array{return array_fill_keys(self::METRICS,0);}
    private static function plus(array &$a,array $b):void {foreach(self::METRICS as $k){demand($a[$k]<=PHP_INT_MAX-$b[$k],'Report amount exceeds supported range',409);$a[$k]+=$b[$k];}}
    public static function line(array $r,int $division,string $start,string $end):array {
        $c=moneyCents($r['amount']);$dv=self::day($r['document_date']);
        demand($c>0 && $dv<=$end && DivisionBirRemittance::sourceFundMatches($r),
            'Invalid original component/fund; review required (component #'.(int)$r['id'].', DV #'.(int)$r['dv_id'].')',409);
        $m=self::blank();$treatment=$r['office_kind']==='DIVISION'?'DIVISION_OWN':($r['disposition']==='SCHOOL_UTILIZATION'?'SCHOOL_UTILIZATION':($r['disposition']==='REMIT'?'SCHOOL_REMIT':'REVIEW'));
        $settled='';$receipt='';$jev='';$reference='';$review=$treatment==='REVIEW'||!preg_match('/^W(?:[ICV])[0-9A-Z]+$/D',(string)$r['atc_code']);$stage='Not applicable';
        if(!empty($r['marker_id'])){
            if((int)$r['marker_org']!==$division){$review=true;$stage='Prior Division BIR evidence; date not attributed';}
            else {
                $l=json_decode((string)$r['marker_details'],true,32,JSON_THROW_ON_ERROR);$h=json_decode((string)$r['header_details'],true,32,JSON_THROW_ON_ERROR);
                demand(is_array($l)&&is_array($h)&&(int)($l['component_id']??0)===(int)$r['id']&&(int)($l['dv_id']??0)===(int)$r['dv_id']&&(int)($l['school_id']??0)===(int)$r['office_id']&&(int)($l['fund_id']??0)===(int)$r['fund_id']&&($l['atc']??'')===$r['atc_code']&&(int)($l['cents']??-1)===$c&&($l['date']??null)===($h['date']??null)&&($l['reference']??null)===($h['reference']??null)&&($l['period']??null)===($h['period']??null)&&trim((string)($l['reference']??''))!=='','Conflicting BIR evidence; review required',409);
                $settled=self::day($l['date']);demand($settled>=$dv,'Settlement predates source DV; review required',409);$reference=(string)$l['reference'];
            }
        }
        if($treatment==='SCHOOL_REMIT'){
            $stage='No Division receipt evidenced at cutoff';
            if(!empty($r['transfer_id'])){
                if((int)$r['transfer_division']!==$division){$review=true;$stage='Prior Division transfer; review responsibility';}
                else {
                    demand((int)$r['transfer_school']===(int)$r['office_id']&&(int)$r['transfer_fund']===(int)$r['fund_id']&&moneyCents($r['transfer_amount'])===$c,'Transfer/source mismatch; review required',409);
                    if(in_array($r['transfer_status'],['DO_ACCOUNTING_PENDING','RECONCILED'],true)){
                        demand($r['transfer_dv_status']==='FINALIZED'&&trim((string)$r['receipt_reference'])!=='','Receipt evidence incomplete; review required',409);
                        $receipt=self::day($r['received_at']);demand($receipt>=$dv,'Receipt predates original DV; review required',409);
                        if($r['transfer_status']==='RECONCILED'){
                            demand(trim((string)$r['jev_reference'])!=='','JEV evidence incomplete; review required',409);
                            $jev=self::day($r['reconciled_at']);demand($jev>=$receipt,'JEV predates receipt; review required',409);
                        }
                        if($receipt<=$end){$stage=$jev!==''&&$jev<=$end?'DO JEV reconciled':'Pending DO accounting';}
                    }
                }
            }
            if($settled!=='')demand($receipt!==''&&$settled>=$receipt,'School BIR evidence lacks matching receipt history; review required',409);
            if($receipt>=$start&&$receipt<=$end)$m['receipts']=$c;
        }elseif(!empty($r['transfer_id'])){demand(false,'Transfer linked to non-school-remittance component',409);}
        if($dv<$start&&($settled===''||$settled>=$start))$m['opening']=$c;
        if($dv>=$start)$m['generated']=$c;
        if($settled!==''&&$settled>=$start&&$settled<=$end)$m['settled']=$c;
        $m['closing']=$m['opening']+$m['generated']-$m['settled'];demand($m['closing']>=0,'Negative reconciliation balance',409);
        if($m['closing']&&$treatment==='SCHOOL_REMIT'){
            if($receipt===''||$receipt>$end){$m['no_receipt']=$c;$review=true;}
            elseif($jev===''||$jev>$end)$m['received_pending_jev']=$c;
            else $m['received_reconciled']=$c;
        }
        // Old REMITTED tax events are NOT proof of BIR payment. School direct
        // remittance or external settlement history requires separate review.
        if($m['closing']&&$r['legacy_remitted']&&($treatment!=='SCHOOL_REMIT'||$receipt===''))$review=true;
        if($review&&$m['closing'])$m['review']=$c;
        return ['id'=>(int)$r['id'],'dv_id'=>(int)$r['dv_id'],'dv_number'=>$r['display_number'],'dv_date'=>$dv,'office_id'=>(int)$r['office_id'],'office'=>$r['office_name'],'fund_id'=>(int)$r['fund_id'],'fund'=>$r['fund_name'],'source'=>$r['source_code'],'fy'=>$r['fiscal_year'],'atc'=>$r['atc_code'],'treatment'=>$treatment,'receipt'=>$receipt!==''&&$receipt<=$end?$receipt:'','jev'=>$jev!==''&&$jev<=$end?$jev:'','settlement'=>$settled!==''&&$settled<=$end?$settled:'','reference'=>$settled!==''&&$settled<=$end?$reference:'','stage'=>$stage,'metrics'=>$m];
    }
    public static function summarize(array $rows,int $division,string $start,string $end):array {
        $total=self::blank();$groups=[];$lines=[];$seen=[];$byTreatment=[];$byAtc=[];
        foreach($rows as $r){$id=(int)$r['id'];demand($id>0&&!isset($seen[$id]),'Duplicate transfer or settlement links; review required',409);$seen[$id]=true;$l=self::line($r,$division,$start,$end);$m=$l['metrics'];
            self::plus($total,$m);$key=json_encode([$l['office_id'],$l['fund_id'],$l['atc'],$l['treatment']],JSON_THROW_ON_ERROR);
            if(!isset($groups[$key]))$groups[$key]=array_intersect_key($l,array_flip(['office','fund','source','fy','atc','treatment']))+['metrics'=>self::blank()];
            self::plus($groups[$key]['metrics'],$m);$byTreatment[$l['treatment']]??=self::blank();self::plus($byTreatment[$l['treatment']],$m);$byAtc[$l['atc']]??=self::blank();self::plus($byAtc[$l['atc']],$m);$lines[]=$l;
        }return ['total'=>$total,'groups'=>array_values($groups),'lines'=>$lines,'by_treatment'=>$byTreatment,'by_atc'=>$byAtc];
    }
    public function report(array $input):array {
        $division=idOf($input,'organization_id');demand(in_array($this->user['role']??'',['DIVISION','SUPER_ADMIN'],true),'Division reporting access required',403);scope($this->db,$this->user,$division);
        $office=one($this->db,"SELECT id,name FROM organizations WHERE id=? AND kind='DIVISION' AND active=1",[$division]);demand($office!==null,'Select an active Division workspace',403);
        $month=(string)($input['month']??date('Y-m',strtotime('first day of last month')));[$start,$end]=self::bounds($month);
        $school=(string)($input['school']??'');demand($school===''||(ctype_digit($school)&&(int)$school>0),'Invalid office filter');
        $source=trim((string)($input['source']??''));$atc=trim((string)($input['atc']??''));$treatment=(string)($input['treatment']??'ALL');
        demand(strlen($source)<=60&&strlen($atc)<=24&&!preg_match('/[\x00-\x1f]/',$source.$atc)&&in_array($treatment,['ALL','DIVISION_OWN','SCHOOL_UTILIZATION','SCHOOL_REMIT','REVIEW'],true),'Invalid filter');
        $scope="((o.kind='SCHOOL' AND o.parent_division_id=?) OR (o.kind='DIVISION' AND o.id=?))";
        $offices=q($this->db,"SELECT o.id,o.name FROM organizations o WHERE $scope ORDER BY o.name",[$division,$division])->fetchAll();
        demand($school===''||in_array((int)$school,array_map('intval',array_column($offices,'id')),true),'Office outside Division scope',403);
        $where=[$scope,"v.status='FINALIZED'",'(v.document_date<=? OR v.document_date IS NULL)','w.amount>0'];$args=[$division,$division,$end];
        if($school!==''){$where[]='o.id=?';$args[]=(int)$school;}if($source!==''){$where[]='f.source_code=?';$args[]=$source;}if($atc!==''){$where[]='w.atc_code=?';$args[]=$atc;}
        if($treatment==='DIVISION_OWN')$where[]="o.kind='DIVISION'";
        elseif($treatment==='SCHOOL_UTILIZATION')$where[]="o.kind='SCHOOL' AND w.disposition='SCHOOL_UTILIZATION'";
        elseif($treatment==='SCHOOL_REMIT')$where[]="o.kind='SCHOOL' AND w.disposition='REMIT'";
        elseif($treatment==='REVIEW')$where[]="o.kind='SCHOOL' AND w.disposition NOT IN ('REMIT','SCHOOL_UTILIZATION')";
        $sql="SELECT w.id,w.dv_id,w.amount,w.atc_code,w.disposition,w.fund_id component_fund,v.fund_id,v.document_date,v.display_number,v.organization_id office_id,o.kind office_kind,o.name office_name,f.name fund_name,f.source_code,f.fiscal_year,
          t.id transfer_id,t.status transfer_status,t.division_id transfer_division,t.organization_id transfer_school,t.fund_id transfer_fund,t.received_at,t.reconciled_at,t.receipt_reference,t.jev_reference,tc.amount transfer_amount,tv.status transfer_dv_status,
          a.id marker_id,a.organization_id marker_org,a.details marker_details,h.details header_details,
          EXISTS(SELECT 1 FROM tax_disposition_events e WHERE e.component_id=w.id AND e.state='REMITTED' AND DATE(e.created_at)<=?) legacy_remitted
          FROM withholding_components w JOIN disbursement_vouchers v ON v.id=w.dv_id JOIN organizations o ON o.id=v.organization_id
          LEFT JOIN funds f ON f.id=v.fund_id AND f.organization_id=v.organization_id
          LEFT JOIN (school_tax_transfer_components tc JOIN school_tax_transfers t ON t.id=tc.transfer_id AND t.status<>'CANCELLED') ON tc.component_id=w.id
          LEFT JOIN disbursement_vouchers tv ON tv.id=t.dv_id AND tv.organization_id=t.organization_id
          LEFT JOIN audit_events a ON a.event_type='BIR_COMPONENT_SETTLED_V1' AND a.entity_type='BIR_COMPONENT' AND a.entity_id=w.id
          LEFT JOIN audit_events h ON h.id=CAST(JSON_UNQUOTE(JSON_EXTRACT(a.details,'$.batch_id')) AS UNSIGNED) AND h.organization_id=a.organization_id AND h.event_type='BIR_SETTLEMENT_EVIDENCE_V1' AND h.entity_type='BIR_EVIDENCE'
          WHERE ".implode(' AND ',$where)." ORDER BY o.name,f.source_code,w.atc_code,v.document_date,w.id LIMIT ".(self::LIMIT+1);
        $rows=q($this->db,$sql,array_merge([$end],$args))->fetchAll();demand(count($rows)<=self::LIMIT,'More than 20,000 historical components. Filter by school, source or ATC; no partial balances are displayed.',409);
        return self::summarize($rows,$division,$start,$end)+compact('division','office','month','start','end','school','source','atc','treatment','offices');
    }
}
