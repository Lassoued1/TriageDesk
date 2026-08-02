<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\Capability;
use App\Models\Attachment;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Serves a stored attachment (FR-1.6). Files live on a private disk, so they are
 * only reachable through this authenticated route; viewing needs ViewTickets
 * (guests included, read-only).
 */
final class DownloadAttachmentController extends Controller
{
    public function __invoke(Attachment $attachment): StreamedResponse
    {
        Gate::authorize(Capability::ViewTickets->value);

        abort_unless(Storage::exists($attachment->path), 404);

        return Storage::download($attachment->path, $attachment->filename);
    }
}
