<?php

namespace App\Http\Controllers\Public;

use App\Enums\DocumentType;
use App\Http\Controllers\Controller;
use App\Models\IssuedDocument;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class DocumentVerificationController extends Controller
{
    public function index(Request $request): Response|RedirectResponse
    {
        $token = $request->string('token')->trim()->toString();

        if ($token !== '') {
            return redirect()->route('verify.show', ['token' => $token]);
        }

        return Inertia::render('public/VerifyDocument', [
            'verified' => false,
            'searched' => false,
            'document' => null,
        ]);
    }

    public function show(string $token): Response
    {
        $document = IssuedDocument::query()
            ->with('student:id,passport_path')
            ->where('verification_token', trim($token))
            ->first();

        if ($document === null) {
            return Inertia::render('public/VerifyDocument', [
                'verified' => false,
                'searched' => true,
                'document' => null,
            ]);
        }

        $snapshot = $document->snapshot_json;
        $snapshotPassport = $snapshot['student']['passport_url'] ?? null;
        $studentPassportPath = $document->student?->passport_path;
        $passportUrl = is_string($snapshotPassport) && $snapshotPassport !== ''
            ? $snapshotPassport
            : ($studentPassportPath !== null ? '/storage/'.$studentPassportPath : null);

        $isExpired = false;
        $validUntil = null;
        if ($document->document_type === DocumentType::Attestation) {
            $validUntilDate = $snapshot['attestation']['valid_until_date'] ?? null;
            if (is_string($validUntilDate) && $validUntilDate !== '') {
                $parsedExpiry = CarbonImmutable::parse($validUntilDate);
                $isExpired = CarbonImmutable::today()->gt($parsedExpiry);
                $validUntil = $snapshot['attestation']['valid_until_display'] ?? $parsedExpiry->format('jS F Y');
            }
        }

        return Inertia::render('public/VerifyDocument', [
            'verified' => true,
            'searched' => true,
            'document' => [
                'document_type' => $document->document_type->value,
                'verification_token' => $document->verification_token,
                'issued_date' => $document->issued_date->format('jS F Y'),
                'printed_count' => $document->printed_count,
                'passport_url' => $passportUrl,
                'is_expired' => $isExpired,
                'valid_until' => $validUntil,
                'snapshot' => $snapshot,
            ],
        ]);
    }
}
