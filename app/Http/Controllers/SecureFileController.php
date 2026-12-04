<?php

namespace App\Http\Controllers;

use App\Domain\Security\SecureFiles;
use App\Models\Media;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Downloads a private file from a SecureFiles link. The route is signed and requires sign-in; the link must have
 * been issued to the signed-in user, and MediaPolicy must still allow it. Route model binding runs under the user's
 * row-level security context, so files the user cannot see are a 404 before this runs.
 */
final class SecureFileController
{
    public function __invoke(Request $request, Media $media, SecureFiles $files): StreamedResponse
    {
        abort_unless((string) $request->query('viewer') === (string) $request->user()?->getAuthIdentifier(), 403);
        Gate::authorize('view', $media);

        return $files->response($media);
    }
}
