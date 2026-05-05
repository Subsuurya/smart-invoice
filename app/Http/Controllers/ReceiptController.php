<?php

namespace App\Http\Controllers;

use App\Events\ReceiptProcessed;
use App\Models\Receipt;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

class ReceiptController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'image' => 'required|file|image|max:2048',
        ]);

        $file = $request->file('image');
        $mime = $file->getMimeType() ?: 'image/jpeg';
        $image = base64_encode((string) file_get_contents($file->getRealPath()));
        $dataUrl = 'data:'.$mime.';base64,'.$image;

        $response = Http::withHeaders([
            'Authorization' => 'Bearer '.config('services.openai.key'),
            'Content-Type' => 'application/json',
        ])->post('https://api.openai.com/v1/chat/completions', [
            'model' => 'gpt-4o-mini',
            'response_format' => [
                'type' => 'json_object',
            ],
            'messages' => [
                [
                    'role' => 'user',
                    'content' => [
                        [
                            'type' => 'text',
                            'text' => 'Extract vendor, amount, and date from this receipt image. Return a JSON object with keys only: vendor (string or null), amount (number or null), date (string Y-m-d or null).',
                        ],
                        [
                            'type' => 'image_url',
                            'image_url' => [
                                'url' => $dataUrl,
                            ],
                        ],
                    ],
                ],
            ],
        ]);

        if (! $response->successful()) {
            return response()->json([
                'error' => 'OpenAI request failed',
                'details' => $response->json(),
            ], 502);
        }

        $data = $response->json();

        $content = $data['choices'][0]['message']['content'] ?? '{}';
        $parsed = is_string($content) ? json_decode($content, true) : [];
        if (! is_array($parsed)) {
            $parsed = [];
        }

        $date = null;
        if (! empty($parsed['date'])) {
            try {
                $date = Carbon::parse($parsed['date'])->format('Y-m-d');
            } catch (\Throwable) {
                $date = null;
            }
        }

        $receipt = Receipt::create([
            'company_id' => auth()->user()->company_id,
            'vendor' => $parsed['vendor'] ?? null,
            'amount' => isset($parsed['amount']) ? (float) $parsed['amount'] : null,
            'date' => $date,
            'raw_response' => $data,
        ]);

        event(new ReceiptProcessed($receipt));

        return response()->json($receipt);
    }

    public function index(): JsonResponse
    {
        $receipts = Receipt::query()
            ->where('company_id', auth()->user()->company_id)
            ->orderByDesc('id')
            ->get();

        return response()->json($receipts);
    }
}
