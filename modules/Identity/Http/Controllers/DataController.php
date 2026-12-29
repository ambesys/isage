<?php

namespace Modules\Identity\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Modules\Identity\Actions\AccountDeletion;
use Modules\Identity\Jobs\BuildDataExport;
use Modules\Identity\Models\AccountDeletionRequest;
use Modules\Identity\Models\DataExportRequest;
use Modules\Identity\Services\IdentityConfirmation;
use Modules\Platform\Services\Audit;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * /app/settings/data: export my data, delete my account. Available to
 * restricted accounts too (docs/NAVIGATION_AND_PERMISSIONS.md §7).
 */
class DataController
{
    public function show(Request $request, IdentityConfirmation $confirmation): Response
    {
        $user = $request->user();
        $deletion = AccountDeletionRequest::query()->where('user_id', $user->id)->where('status', 'cooling_off')->first();

        return Inertia::render('App/Settings/Data', [
            'exports' => DataExportRequest::query()->where('user_id', $user->id)->latest('id')->limit(5)->get()->map(fn (DataExportRequest $e) => [
                'ulid' => $e->ulid, 'status' => $e->status, 'requested_at' => $e->created_at->toDayDateTimeString(),
                'expires_at' => $e->expires_at?->toFormattedDateString(), 'size_kb' => $e->size ? (int) ceil($e->size / 1024) : null,
                'downloadable' => $e->isDownloadable(),
            ]),
            'deletion' => $deletion ? ['scheduled_for' => $deletion->scheduled_for->toDayDateTimeString()] : null,
            'coolingOffDays' => (int) settings('privacy.deletion_cooling_off_days'),
            'isStaff' => $user->isStaff(),
            'identity' => ['has_password' => $user->has_password, 'confirmed' => $confirmation->isRecent($request)],
        ]);
    }

    public function requestExport(Request $request, Audit $audit): RedirectResponse
    {
        $user = $request->user();
        $recent = DataExportRequest::query()->where('user_id', $user->id)->where('status', '!=', 'failed')->where('created_at', '>', now()->subDay())->exists();
        if ($recent) {
            throw ValidationException::withMessages(['export' => 'You can request one export per day. Use the link from your latest export.']);
        }

        $export = DataExportRequest::query()->create(['user_id' => $user->id, 'status' => 'queued']);
        $audit->record('user.data_export_requested', $user, ['export' => $export->ulid], $user->id);
        BuildDataExport::dispatch($export->id);

        return back()->with('success', 'We are preparing your data. You will get a notification and an e-mail with a download link.');
    }

    /** Signed link + signed-in owner only. */
    public function download(Request $request, DataExportRequest $export, Audit $audit): StreamedResponse
    {
        abort_unless($export->user_id === $request->user()->id && $export->isDownloadable(), 404);
        $audit->record('user.data_export_downloaded', $request->user(), ['export' => $export->ulid]);

        return Storage::disk('private_documents')->download((string) $export->file_path, 'my-data-'.now()->format('Y-m-d').'.zip', [
            'Content-Type' => 'application/zip', 'Cache-Control' => 'private, no-store',
        ]);
    }

    public function requestDeletion(Request $request, AccountDeletion $deletion, IdentityConfirmation $confirmation): RedirectResponse
    {
        $confirmation->check($request, $request->user());
        $data = $request->validate([
            ...$confirmation->rules($request->user()),
            'reason' => ['nullable', 'string', 'max:1000'],
            'confirm' => ['accepted'],
        ]);

        $deletion->request($request->user(), $data['reason'] ?? null);

        return back()->with('success', 'Your account is scheduled for deletion. You can cancel until then.');
    }

    public function cancelDeletion(Request $request, AccountDeletion $deletion): RedirectResponse
    {
        $deletion->cancel($request->user());

        return back()->with('success', $request->user()->fresh()?->isActive() ? 'Deletion cancelled. Your account is active again.' : 'Deletion cancelled. Your account is still suspended.');
    }
}
