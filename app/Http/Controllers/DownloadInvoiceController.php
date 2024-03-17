<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Spatie\LaravelPdf\Facades\Pdf;

//use Spatie\LaravelPdf\Facades\Pdf;


class DownloadInvoiceController extends Controller
{
    //
    public function __invoke()
    {
        $number = 8169924;
        return Pdf::view('pdf.invoice',['number' => $number])->download('invoice.pdf');
//        return 'success';
    }
}
