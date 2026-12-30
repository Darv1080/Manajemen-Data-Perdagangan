<?php

namespace App\Http\Controllers;

use App\Models\TradeRecordVersion;
use App\Services\VerificationService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class VerificationController extends Controller
{
    public function __construct(private readonly VerificationService $verificationService) {}

    public function index(Request $request): View
    {
        $tab = $request->string('tab', 'pending_verification')->toString();
        $allowedTabs = ['pending_verification', 'approved', 'rejected', 'superseded'];
        if (! in_array($tab, $allowedTabs, true)) {
            $tab = 'pending_verification';
        }

        $versions = TradeRecordVersion::with([
            'tradeRecord.reporter',
            'tradeRecord.partner',
            'tradeRecord.product',
            'tradeRecord.dataSource',
            'tradeRecord.currentVersion',
            'submitter:id,name,email,role',
            'verifier:id,name,role',
        ])
            ->where('status', $tab)
            ->orderByDesc('submitted_at')
            ->paginate(15)
            ->withQueryString();

        $counts = [
            'pending_verification' => TradeRecordVersion::where('status', 'pending_verification')->count(),
            'approved' => TradeRecordVersion::where('status', 'approved')->count(),
            'rejected' => TradeRecordVersion::where('status', 'rejected')->count(),
            'superseded' => TradeRecordVersion::where('status', 'superseded')->count(),
        ];

        return view('verification.index', compact('versions', 'tab', 'counts'));
    }

    public function approve(Request $request, TradeRecordVersion $version): RedirectResponse
    {
        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->verificationService->approve($version, $request->user(), $validated['notes'] ?? null);
        } catch (AuthorizationException $e) {
            return back()->withErrors(['verification' => $e->getMessage()]);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', "Versi v{$version->version_number} berhasil disetujui & dipublikasikan. Cache dashboard telah diperbarui secara otomatis.");
    }

    public function reject(Request $request, TradeRecordVersion $version): RedirectResponse
    {
        $validated = $request->validate([
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'rejection_reason.required' => 'Alasan penolakan wajib diisi oleh Verifikator.',
            'rejection_reason.min' => 'Alasan penolakan minimal 5 karakter agar jelas bagi Operator.',
        ]);

        try {
            $this->verificationService->reject($version, $request->user(), $validated['rejection_reason']);
        } catch (AuthorizationException $e) {
            return back()->withErrors(['verification' => $e->getMessage()]);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        return back()->with('success', "Versi v{$version->version_number} telah ditolak beserta alasan penolakan. Operator dapat memperbaiki dan mengajukan ulang.");
    }

    public function bulkApprove(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'version_ids' => ['required', 'array', 'min:1'],
            'version_ids.*' => ['integer', 'distinct'],
            'notes' => ['nullable', 'string', 'max:500'],
        ], [
            'version_ids.required' => 'Pilih minimal satu data untuk disetujui secara massal.',
            'version_ids.min' => 'Pilih minimal satu data untuk disetujui secara massal.',
        ]);

        try {
            $result = $this->verificationService->bulkApprove(
                $validated['version_ids'],
                $request->user(),
                $validated['notes'] ?? null
            );
        } catch (AuthorizationException $e) {
            return back()->withErrors(['verification' => $e->getMessage()]);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        if ($result['approved_count'] === 0) {
            $detail = collect($result['skipped'])->map(fn ($s) => "#{$s['id']}: {$s['reason']}")->implode(' | ');

            return back()->withErrors(['verification' => 'Tidak ada data yang disetujui. '.$detail]);
        }

        $msg = "{$result['approved_count']} data berhasil disetujui & dipublikasikan. Cache dashboard telah diperbarui.";
        if ($result['skipped_count'] > 0) {
            $msg .= " ({$result['skipped_count']} data dilewati karena tidak valid / pengajuan sendiri.)";
        }

        return back()->with('success', $msg);
    }

    public function bulkReject(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'version_ids' => ['required', 'array', 'min:1'],
            'version_ids.*' => ['integer', 'distinct'],
            'rejection_reason' => ['required', 'string', 'min:5', 'max:1000'],
        ], [
            'version_ids.required' => 'Pilih minimal satu data untuk ditolak secara massal.',
            'version_ids.min' => 'Pilih minimal satu data untuk ditolak secara massal.',
            'rejection_reason.required' => 'Alasan penolakan wajib diisi oleh Verifikator.',
            'rejection_reason.min' => 'Alasan penolakan minimal 5 karakter agar jelas bagi Operator.',
        ]);

        try {
            $result = $this->verificationService->bulkReject(
                $validated['version_ids'],
                $request->user(),
                $validated['rejection_reason']
            );
        } catch (AuthorizationException $e) {
            return back()->withErrors(['verification' => $e->getMessage()]);
        } catch (ValidationException $e) {
            return back()->withErrors($e->errors());
        }

        if ($result['rejected_count'] === 0) {
            $detail = collect($result['skipped'])->map(fn ($s) => "#{$s['id']}: {$s['reason']}")->implode(' | ');

            return back()->withErrors(['verification' => 'Tidak ada data yang ditolak. '.$detail]);
        }

        $msg = "{$result['rejected_count']} data berhasil ditolak beserta alasan penolakan.";
        if ($result['skipped_count'] > 0) {
            $msg .= " ({$result['skipped_count']} data dilewati karena tidak valid / pengajuan sendiri.)";
        }

        return back()->with('success', $msg);
    }
}
