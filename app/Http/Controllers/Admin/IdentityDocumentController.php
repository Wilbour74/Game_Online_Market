<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\SellerProfile;
use App\Models\User;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Seul point d'accès à une pièce d'identité. La route est hors du groupe `auth`
 * pour répondre 403, et non une redirection, à un invité comme à un acheteur.
 */
class IdentityDocumentController extends Controller
{
    public function __invoke(User $user): StreamedResponse
    {
        Gate::authorize('viewIdentityDocument', $user);

        $path = $user->sellerProfile?->identity_document_path;
        $disk = Storage::disk(SellerProfile::DISK);

        abort_if($path === null || ! $disk->exists($path), 404);

        $extension = pathinfo($path, PATHINFO_EXTENSION);

        return $disk->response($path, "piece-identite-{$user->id}.{$extension}", [
            'Cache-Control' => 'private, no-store',
            'X-Content-Type-Options' => 'nosniff',
            'X-Robots-Tag' => 'noindex',
        ], 'inline');
    }
}
