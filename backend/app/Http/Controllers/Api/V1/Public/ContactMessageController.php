<?php

namespace App\Http\Controllers\Api\V1\Public;

use App\Http\Controllers\Controller;
use App\Models\ContactMessage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class ContactMessageController extends Controller
{
    /**
     * Store a public contact message.
     */
    public function store(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'full_name' => [
                'required',
                'string',
                'max:255',
            ],
            'email' => [
                'nullable',
                'email',
                'max:255',
            ],
            'phone' => [
                'nullable',
                'string',
                'max:20',
            ],
            'subject' => [
                'nullable',
                'string',
                'max:255',
            ],
            'message' => [
                'required',
                'string',
                'max:5000',
            ],
        ]);

        if (
            blank($validated['email'] ?? null) &&
            blank($validated['phone'] ?? null)
        ) {
            throw ValidationException::withMessages([
                'contact' => [
                    'Please provide either an email address or phone number.',
                ],
            ]);
        }

        $contactMessage = ContactMessage::create([
            'full_name' => trim($validated['full_name']),
            'email' => filled($validated['email'] ?? null)
                ? trim($validated['email'])
                : null,
            'phone' => filled($validated['phone'] ?? null)
                ? trim($validated['phone'])
                : null,
            'subject' => filled($validated['subject'] ?? null)
                ? trim($validated['subject'])
                : null,
            'message' => trim($validated['message']),
            'status' => 'new',
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Your message has been submitted successfully.',
            'data' => [
                'id' => $contactMessage->id,
            ],
        ], 201);
    }
}
