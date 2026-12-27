<?php

namespace App\Http\Controllers;

use App\Models\PdfExport;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

class PdfExportController extends Controller
{
    public function download(Request $request, PdfExport $pdfExport): BinaryFileResponse
    {
        abort_unless((int) $pdfExport->user_id === (int) $request->user()->id, 404);

        $this->ensureTenant($pdfExport);

        abort_unless($pdfExport->isDownloadable(), 404);

        return response()->download(
            Storage::disk('local')->path($pdfExport->path),
            $pdfExport->filename,
            ['Content-Type' => 'application/pdf'],
        );
    }
}
