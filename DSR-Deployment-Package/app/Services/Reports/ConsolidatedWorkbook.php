<?php

namespace App\Services\Reports;

use App\Models\DailySalesReport;
use App\Models\EmailSubmission;
use App\Models\InventoryValuationReport;
use App\Models\ProcessingError;
use App\Models\Report;
use App\Models\SageSalesReport;
use App\Models\Staff;
use App\Models\Branch;
use Carbon\CarbonPeriod;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Chart\Chart;
use PhpOffice\PhpSpreadsheet\Chart\DataSeries;
use PhpOffice\PhpSpreadsheet\Chart\DataSeriesValues;
use PhpOffice\PhpSpreadsheet\Chart\Layout;
use PhpOffice\PhpSpreadsheet\Chart\Legend;
use PhpOffice\PhpSpreadsheet\Chart\PlotArea;
use PhpOffice\PhpSpreadsheet\Chart\Title;
use PhpOffice\PhpSpreadsheet\Style\Fill;
use PhpOffice\PhpSpreadsheet\Style\Conditional;
use PhpOffice\PhpSpreadsheet\Worksheet\Table;
use PhpOffice\PhpSpreadsheet\Worksheet\Table\TableStyle;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;

class ConsolidatedWorkbook
{
    public function generate(?string $from = null, ?string $to = null, ?string $branchCode = null): Spreadsheet
    {
        $from ??= now(config('dsr.timezone'))->startOfMonth()->toDateString();
        $to ??= now(config('dsr.timezone'))->toDateString();
        $branches = Branch::query()->where('active', true)->when($branchCode, fn ($q) => $q->where('code', $branchCode))->get();
        $branchIds = $branches->pluck('id');
        $reports = DailySalesReport::with(['branch', 'transactions', 'sourceAttachment.submission.staff'])->whereIn('branch_id', $branchIds)->whereBetween('report_date', [$from, $to])->orderBy('report_date')->get();
        $oldReports = Report::whereIn('branch', $branches->pluck('code'))->whereBetween('date', [$from, $to])->orderBy('date')->get();
        $inventory = InventoryValuationReport::with('items')->whereBetween('report_date', [$from, $to])->latest('snapshot_at')->get();
        $sage = SageSalesReport::with('items')->where(function ($q) use ($from, $to) { $q->whereBetween('date_from', [$from, $to])->orWhereBetween('date_to', [$from, $to]); })->get();
        $submissions = EmailSubmission::with(['staff.branch', 'attachments.reportType'])->whereBetween('message_date', [$from.' 00:00:00', $to.' 23:59:59'])->when($branchCode, fn($q) => $q->where(function($query) use ($branchIds) { $query->whereNull('staff_id')->orWhereHas('staff', fn($staff) => $staff->whereIn('branch_id',$branchIds)); }))->latest('message_date')->get();
        $errors = ProcessingError::with(['submission', 'attachment'])->whereBetween('created_at', [$from.' 00:00:00', $to.' 23:59:59'])->latest()->get();
        $transactions = $reports->flatMap(fn ($r) => $r->transactions->map(fn ($t) => ['date'=>$r->report_date->toDateString(),'branch'=>$r->branch->code,'category'=>$t->category,'item'=>$t->item_name,'serial'=>$t->serial_number,'job_card'=>$t->job_card_number,'description'=>$t->description,'quantity'=>$t->quantity,'amount'=>$t->amount,'staff'=>$r->sourceAttachment?->submission?->sender_email]));
        $workbook = new Spreadsheet();
        $workbook->removeSheetByIndex(0);

        $daily = $reports->map(fn ($r) => [$r->report_date->toDateString(),$r->branch->code,$r->business_unit_leader,$r->sourceAttachment?->submission?->sender_email,$r->device_sales_total,$r->out_of_warranty_total,$r->in_warranty_total,$r->accessories_total,$r->airtime_total,$r->lines_total,$r->simex_total,$r->mpesa_total,$r->grand_total_sales,$r->deposit_utilised,$r->paybill,$r->bank_deposits,$r->cash,$r->total_banking,$r->variance,$r->validation_status]);
        $dashboardRows = [
            ['Date range',"$from to $to"],['Daily sales return total', $reports->sum('grand_total_sales')],['Daily sales return banking', $reports->sum('total_banking')],['Sales less banking variance', $reports->sum(fn($r)=>(float)$r->grand_total_sales-(float)$r->total_banking)],['Sage sales analysis total (separate)', $sage->sum('total_sales_amount')],['Sage profit (separate)', $sage->sum('total_profit')],['Latest inventory snapshot total', $inventory->first()?->total_inventory_value],['Email submissions', $submissions->count()],['Open exceptions', $errors->where('status','open')->count()],
        ];
        $dashboardRows[]=['Daily sales returns by report date',''];
        foreach($reports->groupBy(fn($r)=>$r->report_date->toDateString())->sortKeys() as $day=>$group)$dashboardRows[]=[$day,$group->sum('grand_total_sales')];
        $dashboardRows[]=['Weekly sales returns (week starts Monday)',''];
        foreach($reports->groupBy(fn($r)=>$r->report_date->copy()->startOfWeek(\Carbon\Carbon::MONDAY)->toDateString())->sortKeys() as $week=>$group)$dashboardRows[]=[$week,$group->sum('grand_total_sales')];
        $dashboardRows[]=['Monthly sales returns',''];
        foreach($reports->groupBy(fn($r)=>$r->report_date->format('Y-m'))->sortKeys() as $period=>$group)$dashboardRows[]=[$period,$group->sum('grand_total_sales')];
        $dashboardSheet=$this->sheet($workbook, 'Management Dashboard', ['Metric','Value'], $dashboardRows);
        $dailySheet=$this->sheet($workbook, 'Daily Sales Summary', ['Date','Branch','Business Unit Leader','Sender Email','Devices','Out Warranty','In Warranty','Accessories','Airtime','Lines','SIMEX','M-Pesa','Grand Sales','Deposit Utilised','Paybill','Bank Deposits','Cash','Total Banking','Variance','Status'], $daily->all());
        $dailyEnd=count($daily)+1;
        if($daily->isNotEmpty()){
            $dashboardSheet->setCellValue('B3',"=SUM('Daily Sales Summary'!M2:M{$dailyEnd})");
            $dashboardSheet->setCellValue('B4',"=SUM('Daily Sales Summary'!R2:R{$dailyEnd})");
            $dashboardSheet->setCellValue('B5','=B3-B4');
        }else{
            $dashboardSheet->setCellValue('B3',0);$dashboardSheet->setCellValue('B4',0);$dashboardSheet->setCellValue('B5',0);
        }
        $dailyTotalRow=count($daily)+2;
        if($daily->isNotEmpty()){
            $dailySheet->setCellValue('A'.$dailyTotalRow,'TOTAL');
            foreach(['E','F','G','H','I','J','K','L','M','N','O','P','Q','R','S'] as $column) $dailySheet->setCellValue($column.$dailyTotalRow,"=SUM({$column}2:{$column}".($dailyTotalRow-1).')');
        }
        $this->statusFormatting($dailySheet,'T',2,$dailyTotalRow-1);
        $branchSheet=$this->sheet($workbook, 'Branch Performance', ['Branch','Target / Day','Daily Sales Returns','Gross Profit (legacy reports)','Report Count'], $branches->map(fn($b)=>[$b->code,$b->daily_target,$reports->where('branch_id',$b->id)->sum('grand_total_sales'),$oldReports->where('branch',$b->code)->sum('gp'),$reports->where('branch_id',$b->id)->count()])->all());
        if($branches->isNotEmpty()) $this->branchChart($branchSheet,$branches->count());
        $this->sheet($workbook, 'Device Sales', ['Date','Branch','Item / Model','IMEI / Serial','Quantity','Amount','Submitter Email'], $transactions->where('category','device')->map(fn($r)=>[$r['date'],$r['branch'],$r['item'],$r['serial'],$r['quantity'],$r['amount'],$r['staff']])->values()->all());
        $this->sheet($workbook, 'Service Revenue', ['Date','Branch','Warranty Category','Service / Item','IMEI / Serial','Job Card','Description','Amount'], $transactions->whereIn('category',['service_out','service_in'])->map(fn($r)=>[$r['date'],$r['branch'],$r['category'],$r['item'],$r['serial'],$r['job_card'],$r['description'],$r['amount']])->values()->all());
        $this->sheet($workbook, 'Accessories Sales', ['Date','Branch','Accessory','Quantity','Amount'], $transactions->where('category','accessory')->map(fn($r)=>[$r['date'],$r['branch'],$r['item'],$r['quantity'],$r['amount']])->values()->all());
        $this->sheet($workbook, 'Airtime and Lines', ['Date','Branch','Airtime','Lines'], $reports->map(fn($r)=>[$r->report_date->toDateString(),$r->branch->code,$r->airtime_total,$r->lines_total])->all());
        $this->sheet($workbook, 'SIMEX and M-Pesa', ['Date','Branch','SIMEX','M-Pesa'], $reports->map(fn($r)=>[$r->report_date->toDateString(),$r->branch->code,$r->simex_total,$r->mpesa_total])->all());
        $this->sheet($workbook, 'Cash and Banking', ['Date','Branch','Sales','Deposit Utilised','Paybill','Bank Deposits','Cash','Total Banking','Variance'], $reports->map(fn($r)=>[$r->report_date->toDateString(),$r->branch->code,$r->grand_total_sales,$r->deposit_utilised,$r->paybill,$r->bank_deposits,$r->cash,$r->total_banking,$r->variance])->all());
        $this->sheet($workbook, 'Inventory Valuation', ['Snapshot Date','Snapshot Time','Item Code','Description','Warehouse','Product Group','Unit Cost','Quantity On Hand','Inventory Value','Report Total','Reconciliation Status'], $inventory->flatMap(fn($r)=>$r->items->map(fn($i)=>[$r->report_date->toDateString(),$r->snapshot_at?->toDateTimeString(),$i->item_code,$i->item_description,$i->warehouse,$i->product_group,$i->unit_cost,$i->quantity_on_hand,$i->inventory_value,$r->total_inventory_value,$r->validation_status]))->all());
        $this->sheet($workbook, 'Sage Sales Analysis', ['Date From','Date To','Project','Item Code','Description','Quantity','Sales Amount','Cost','Profit','Profit %','Markup %','Report Total Sales','Report Total Profit','Status'], $sage->flatMap(fn($r)=>$r->items->map(fn($i)=>[$r->date_from?->toDateString(),$r->date_to?->toDateString(),$r->project_code,$i->item_code,$i->item_description,$i->quantity_sold,$i->sales_amount,$i->cost,$i->profit,$i->profit_percent,$i->markup_percent,$r->total_sales_amount,$r->total_profit,$r->validation_status]))->all());
        $staffRows = Staff::with('branch')->get()->map(fn($s)=>[$s->name,$s->email,$s->branch?->code,$s->is_business_unit_leader?'Yes':'No',$s->expected_daily_submission?'Yes':'No',$s->active?'Active':'Inactive',$submissions->where('staff_id',$s->id)->count()]);
        $this->sheet($workbook, 'Staff Performance', ['Name','Email','Branch','Business Unit Leader','Expected Daily','Status','Emails In Period'], $staffRows->all());
        $tracking = $submissions->flatMap(fn($m)=>$m->attachments->isEmpty()?collect([[$m->message_date?->toDateTimeString(),$m->sender_email,$m->staff?->name,$m->staff?->branch?->code,$m->subject,$m->message_id,$m->status,'','','','Email received']]):$m->attachments->map(fn($a)=>[$m->message_date?->toDateTimeString(),$m->sender_email,$m->staff?->name,$m->staff?->branch?->code,$m->subject,$m->message_id,$m->status,$a->original_filename,$a->reportType?->name,$a->status,'Email received']));
        $expectedStaff=Staff::with('branch')->where('active',true)->where('expected_daily_submission',true)->whereIn('branch_id',$branchIds)->get();
        foreach(CarbonPeriod::create($from,$to) as $day){
            foreach($expectedStaff as $person){
                $received=$submissions->contains(fn($m)=>$m->staff_id===$person->id && $m->message_date?->toDateString()===$day->toDateString());
                if(!$received)$tracking->push([$day->toDateString(),$person->email,$person->name,$person->branch?->code,'','','missing_submission','','','not_received']);
            }
        }
        $submissionSheet=$this->sheet($workbook, 'Submission Tracking', ['Received At','Sender','Mapped Staff','Branch','Subject','Message ID','Status','Attachment','Report Type','Attachment Status','Expected Submission'], $tracking->all());
        $this->statusFormatting($submissionSheet,'G',2,$submissionSheet->getHighestDataRow());
        $this->statusFormatting($submissionSheet,'J',2,$submissionSheet->getHighestDataRow());
        $this->statusFormatting($submissionSheet,'K',2,$submissionSheet->getHighestDataRow());
        $errorSheet=$this->sheet($workbook, 'Exceptions and Errors', ['Created','Stage','Status','Attempts','Sender','Attachment','Error Type','Message'], $errors->map(fn($e)=>[$e->created_at?->toDateTimeString(),$e->stage,$e->status,$e->attempts,$e->submission?->sender_email,$e->attachment?->original_filename,$e->error_class,$e->message])->all());
        $this->statusFormatting($errorSheet,'C',2,$errorSheet->getHighestDataRow());
        return $workbook;
    }

    public function write(Spreadsheet $workbook, $stream): void { $writer=new Xlsx($workbook);$writer->setIncludeCharts(true);$writer->save($stream); }

    private function sheet(Spreadsheet $book, string $title, array $headers, array $rows): Worksheet
    {
        $sheet = $book->createSheet(); $sheet->setTitle($title); $sheet->fromArray([$headers, ...$rows], null, 'A1');
        $sheet->freezePane('A2');
        if($rows){
            static $tableId=0; $tableId++;
            $table=new Table('A1:'.$sheet->getHighestDataColumn().$sheet->getHighestDataRow(),'TricomData'.$tableId);
            $style=new TableStyle(); $style->setTheme(TableStyle::TABLE_STYLE_MEDIUM2); $style->setShowRowStripes(true); $table->setStyle($style); $sheet->addTable($table);
        } else $sheet->setAutoFilter($sheet->calculateWorksheetDimension());
        $sheet->getStyle('1:1')->applyFromArray(['font'=>['bold'=>true,'color'=>['rgb'=>'FFFFFF']],'fill'=>['fillType'=>Fill::FILL_SOLID,'startColor'=>['rgb'=>'145B43']]]);
        foreach (range(1, count($headers)) as $col) {
            $header=(string)$headers[$col-1];
            $width=match(true){str_contains(mb_strtolower($header),'message')=>46,str_contains(mb_strtolower($header),'description')=>34,str_contains(mb_strtolower($header),'email')=>30,str_contains(mb_strtolower($header),'subject')=>32,default=>max(12,min(24,mb_strlen($header)*1.15))};
            $sheet->getColumnDimensionByColumn($col)->setAutoSize(false)->setWidth($width);
        }
        $sheet->getDefaultRowDimension()->setRowHeight(-1);
        return $sheet;
    }

    private function statusFormatting(Worksheet $sheet,string $column,int $start,int $end):void
    {
        if($end<$start)return;
        $range="{$column}{$start}:{$column}{$end}";
        $red=new Conditional();$red->setConditionType(Conditional::CONDITION_CONTAINSTEXT);$red->setOperatorType(Conditional::OPERATOR_CONTAINSTEXT);$red->setText('failed');$red->getStyle()->getFill()->setFillType(Fill::FILL_SOLID);$red->getStyle()->getFill()->getStartColor()->setARGB('FFFFE4DE');$red->getStyle()->getFont()->getColor()->setARGB('FF9A351F');
        $amber=clone $red;$amber->setText('review');$amber->getStyle()->getFill()->getStartColor()->setARGB('FFFFF1CC');$amber->getStyle()->getFont()->getColor()->setARGB('FF805B13');
        $green=clone $red;$green->setText('received');$green->getStyle()->getFill()->getStartColor()->setARGB('FFE5F4E9');$green->getStyle()->getFont()->getColor()->setARGB('FF236447');
        $missing=clone $red;$missing->setText('not_received');$missing->getStyle()->getFill()->getStartColor()->setARGB('FFFFE4DE');
        $sheet->getStyle($range)->setConditionalStyles([$red,$amber,$green,$missing]);
    }

    private function branchChart(Worksheet $sheet,int $count):void
    {
        $end=$count+1;
        $categories=[new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_STRING,"'Branch Performance'!A2:A{$end}",null,$count)];
        $values=[new DataSeriesValues(DataSeriesValues::DATASERIES_TYPE_NUMBER,"'Branch Performance'!C2:C{$end}",null,$count)];
        $series=new DataSeries(DataSeries::TYPE_BARCHART,DataSeries::GROUPING_CLUSTERED,range(0,count($values)-1),[], $categories,$values);
        $series->setPlotDirection(DataSeries::DIRECTION_COL);
        $chart=new Chart('tricom_branch_sales',new Title('Daily Sales Returns by Branch'),new Legend(Legend::POSITION_BOTTOM,null,false),new PlotArea(new Layout(),[$series]));
        $chart->setTopLeftPosition('G2');$chart->setBottomRightPosition('O20');$sheet->addChart($chart);
    }
}
