<?php
declare(strict_types=1);
require __DIR__.'/../../private/app/Domain.php';
require_once __DIR__.'/../../private/app/ActualProcurementReport.php';
require_once __DIR__.'/../../private/app/ProcurementDocumentDates.php';
require_once __DIR__.'/../../private/app/TextbookReceiptDistributionRules.php';
require_once __DIR__.'/../../private/app/TravelDtePolicy.php';
$results=[];
function verify(string $name,callable $fn):void {global $results;try{if($fn()===false)throw new RuntimeException('Assertion failed');$results[]=['name'=>$name,'status'=>'PASS'];}catch(Throwable $e){$results[]=['name'=>$name,'status'=>'FAIL','error'=>$e->getMessage()];}}
function rejects(callable $fn):bool {try{$fn();return false;}catch(DomainError|DomainException|InvalidArgumentException){return true;}}
verify('APP inclusive same-day filter',fn()=>ActualProcurementReport::dates('2026-11-01','2026-11-01','2026-12-03'));
verify('APP reversed period rejected',fn()=>rejects(fn()=>ActualProcurementReport::dates('2026-11-02','2026-11-01','2026-12-03')));
verify('APP separate fiscal years',fn()=>rejects(fn()=>ActualProcurementReport::dates('2025-12-31','2026-01-01','2026-12-03')));
verify('APP invalid calendar day rejected',fn()=>rejects(fn()=>ActualProcurementReport::dates('2026-02-30','2026-03-01','2026-12-03')));
$dv=['id'=>1,'net'=>'900.00'];$check=['id'=>1,'dv_id'=>1,'status'=>'RELEASED','bank_account_id'=>1,'amount'=>'900.00','check_number'=>'SYNTHETIC-001','replaces_check_id'=>null];$events=[['check_id'=>1,'event_type'=>'ISSUED'],['check_id'=>1,'event_type'=>'RELEASED']];
verify('Released check with issue and release evidence qualifies',fn()=>ActualProcurementReport::checkPayment($dv,[$check],$events)===null);
verify('Unreleased instrument does not establish payment',fn()=>ActualProcurementReport::checkPayment($dv,[array_replace($check,['status'=>'ISSUED'])],[$events[0]])!==null);
verify('Net check mismatch excluded',fn()=>ActualProcurementReport::checkPayment($dv,[array_replace($check,['amount'=>'899.99'])],$events)!==null);
verify('Duplicate release evidence excluded',fn()=>ActualProcurementReport::checkPayment($dv,[$check],[...$events,$events[1]])!==null);
verify('Foreign bank scope excluded',fn()=>ActualProcurementReport::checkPayment($dv,[$check+['bank_scope_id'=>0]],$events)!==null);
verify('Future procurement document date rejected',fn()=>rejects(fn()=>ProcurementDocumentDates::date('2100-01-01','document date')));
verify('Leap-day documentary date retained',fn()=>ProcurementDocumentDates::date('2024-02-29','document date')==='2024-02-29');
$adjustment=['kind'=>'OUTSTANDING_CHECK','side'=>'BANK','evidence'=>'Synthetic check register','source_key'=>'CHECK:1','cents'=>10000];
verify('Outstanding check adjusts bank only',fn()=>FinancialClosePolicy::reconcile(100000,90000,[$adjustment])['balanced']);
verify('Duplicate bank adjustment rejected',fn()=>rejects(fn()=>FinancialClosePolicy::reconcile(100000,90000,[$adjustment,$adjustment])));
verify('Wrong-side bank adjustment rejected',fn()=>rejects(fn()=>FinancialClosePolicy::reconcile(100000,90000,[array_replace($adjustment,['side'=>'BOOK'])])));
$basis=['organization_id'=>11,'bank_account_id'=>1,'period'=>'2026-11','cutoff'=>'2026-11-30','provenance'=>'HISTORICAL_RECONSTRUCTION'];
$payload=array_fill_keys(['accounting','tax','checks','credits','allocation','signatories','reconciliation'],[]);$snapshot=FinancialClosePolicy::snapshot($basis,$payload);
verify('Report snapshot integrity verifies',fn()=>FinancialClosePolicy::verifySnapshot($snapshot));
$tampered=$snapshot;$tampered['body']['payload']['signatories']=['name'=>'Different synthetic person'];
verify('Changed signatory invalidates snapshot hash',fn()=>!FinancialClosePolicy::verifySnapshot($tampered));
verify('Textbook receipts reconcile serviceable, damaged and held quantities',fn()=>TextbookReceiptDistributionRules::externalReceiptLine(10,9,7,1,1)['shortage']===1);
verify('Textbook dispatch cannot consume reserved copies',fn()=>rejects(fn()=>TextbookReceiptDistributionRules::dispatchLine(10,8,3)));
verify('Textbook receipt cannot exceed dispatch',fn()=>rejects(fn()=>TextbookReceiptDistributionRules::acceptDispatchLine(10,9,2)));
verify('Historical travel plan does not invent DTE worksheet',fn()=>TravelDtePolicy::normalize(null,'2026-11-01','2026-11-02')===null);
verify('Invalid travel geography rejected before computation',fn()=>rejects(fn()=>TravelDtePolicy::normalize(['province'=>'Synthetic unknown place','region'=>'NCR'],'2026-11-01','2026-11-02')));
echo json_encode(['scope'=>'Executed current pure report, date, bank, textbook and travel rules; not full financial transaction or print-export acceptance','results'=>$results],JSON_PRETTY_PRINT)."\n";
exit(array_filter($results,fn($r)=>$r['status']==='FAIL')?1:0);
