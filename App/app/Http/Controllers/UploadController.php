<?php

namespace App\Http\Controllers;

use App\Models\UploadBatch;
use App\Services\FileImportService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class UploadController extends Controller
{
    public function __construct(private readonly FileImportService $fileImportService) {}

    public function index(): View
    {
        $batches = UploadBatch::with('uploader:id,name')
            ->orderByDesc('created_at')
            ->paginate(10);

        return view('upload.index', compact('batches'));
    }

    public function downloadTemplate(): Response
    {
        $csv = "reporter,partner,hs_code,year,trade_type,value_usd,source\n";
        $csv .= "Indonesia,China,1511,2024,Export,850000,Trade Map\n";
        $csv .= "Indonesia,China,1511,2024,Export,850000,Trade Map\n";
        $csv .= "Indonesia,China,1511,2024,Export,870000,UN Comtrade\n";
        $csv .= "Indonesia,China,1511,2024,Export,880000,Trade Map\n";
        $csv .= "Indonesia,Singapore,0901,2024,Export,195000,Trade Map\n";

        return response($csv, 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template_upload_perdagangan_kemenlu.csv"',
        ]);
    }

    public function preview(Request $request): View|RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt,xls,xlsx', 'max:10240'],
            'reporter' => ['nullable', 'string', 'max:120'],
            'partner' => ['nullable', 'string', 'max:120'],
            'trade_type' => ['nullable', 'in:export,import,'],
            'source' => ['nullable', 'string', 'max:120'],
        ]);

        try {
            $preview = $this->fileImportService->previewUpload(
                $request->file('file'),
                $request->user(),
                $request->only(['reporter', 'partner', 'trade_type', 'source'])
            );
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors())->withInput();
        }

        $batches = UploadBatch::with('uploader:id,name')
            ->orderByDesc('created_at')
            ->paginate(10);

        return view('upload.index', compact('batches', 'preview'));
    }

    public function commit(Request $request, UploadBatch $batch): RedirectResponse
    {
        $includeRevisions = $request->boolean('include_revisions', true);

        try {
            $result = $this->fileImportService->commitBatch($batch, $request->user(), $includeRevisions);
        } catch (ValidationException $e) {
            return redirect()->route('upload.index')->withErrors($e->errors());
        }

        return redirect()->route('upload.index')->with(
            'success',
            "Batch #{$batch->id} berhasil di-commit ke antrean Pending Verification: {$result['committed_new']} data baru, {$result['committed_revisions']} usulan revisi, {$result['skipped_duplicates']} duplikat dilewati."
        );
    }
}
