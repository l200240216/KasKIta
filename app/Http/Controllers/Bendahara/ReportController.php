<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Services\ReportExporter;
use App\Services\ReportService;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\View\View;

class ReportController extends Controller
{
    public function __construct(private ReportService $reports) {}

    public function index(Request $request): View
    {
        $report=$this->read($request);
        $page=(int)($request->validate(['page'=>['nullable','integer','min:1']])['page']??1);
        $count=$report['transactions']->count();
        $perPage=10;
        $page=min($page,max(1,(int)ceil($count/$perPage)));
        $items=new LengthAwarePaginator(
            $report['transactions']->forPage($page,$perPage)->values(),
            $count,$perPage,$page,
            ['path'=>route('bendahara.laporan.index'),'query'=>['bulan'=>$report['month'],'tahun'=>$report['year']]]
        );

        return view('bendahara.reports.index',['report'=>$report,'items'=>$items]);
    }

    public function pdf(Request $request,ReportExporter $exporter): Response
    {
        $report=$this->read($request);
        return $this->download($exporter->pdf($report),$report['filename'].'.pdf','application/pdf');
    }

    public function excel(Request $request,ReportExporter $exporter): Response
    {
        $report=$this->read($request);
        return $this->download($exporter->excel($report),$report['filename'].'.xlsx','application/vnd.openxmlformats-officedocument.spreadsheetml.sheet');
    }

    private function read(Request $request): array
    {
        $data=$request->validate([
            'bulan'=>['nullable','integer','between:1,12'],
            'tahun'=>['nullable','integer','between:2000,2100'],
        ]);

        return $this->reports->monthly((int)($data['bulan']??now()->month),(int)($data['tahun']??now()->year),$request->user());
    }

    private function download(string $bytes,string $filename,string $mime): Response
    {
        return response($bytes,200,[
            'Content-Type'=>$mime,
            'Content-Disposition'=>'attachment; filename="'.$filename.'"',
            'Content-Length'=>(string)strlen($bytes),
            'Cache-Control'=>'private, no-store',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }
}
