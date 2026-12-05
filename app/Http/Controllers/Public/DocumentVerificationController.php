<?php

namespace App\Http\Controllers\Public;

use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use Inertia\Inertia;
use Inertia\Response;

class DocumentVerificationController extends Controller
{
    public function show(string $token): Response
    {
        $document = IssuedDocument::query()
            ->where('verification_token', trim($token))
            ->first();

        if ($document === null) {
            return Inertia::render('public/VerifyDocument', [
                'verified' => false,
                'document' => null,
            ]);
        }

        return Inertia::render('public/VerifyDocument', [
            'verified' => true,
            'document' => [
                'document_type' => $document->document_type->value,
                'verification_token' => $document->verification_token,
                'issued_date' => $document->issued_date->format('jS F Y'),
                'printed_count' => $document->printed_count,
                'snapshot' => $document->snapshot_json,
            ],
        ]);
    }
}
