<?php

namespace Modules\AI\Http\Controllers;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class AIController extends Controller
{
    /**
     * AI Chat Completions API
     */
    public function index(Request $request): JsonResponse|StreamedResponse
    {
        try {
            // NVIDIA API configuration
            $apiKey = env('NVIDIA_API_KEY', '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');
            $invokeUrl = env('NVIDIA_INVOKE_URL', 'https://integrate.api.nvidia.com/v1/chat/completions');

            if (empty($apiKey)) {
                return response()->json([
                    'success' => false,
                    'message' => 'NVIDIA API key not configured',
                ], 500);
            }

            // Request parameters with defaults
            $model = $request->input('model', 'mistralai/mistral-small-4-119b-2603');
            $reasoningEffort = $request->input('reasoning_effort', 'high');
            $maxTokens = (int) $request->input('max_tokens', 16384);
            $temperature = (float) $request->input('temperature', 0.10);
            $topP = (float) $request->input('top_p', 1.00);
            $stream = filter_var($request->input('stream', false), FILTER_VALIDATE_BOOLEAN);
            $messages = $request->input('messages', []);

            // Validate messages
            if (!is_array($messages) || empty($messages)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Messages must be a non-empty array',
                ], 422);
            }

            // Check if messages have content
            $hasContent = false;
            foreach ($messages as $message) {
                if (isset($message['content']) && !empty(trim($message['content']))) {
                    $hasContent = true;
                    break;
                }
            }

            if (!$hasContent) {
                return response()->json([
                    'success' => false,
                    'message' => 'Messages must contain non-empty content',
                ], 422);
            }

            // Headers
            $headers = [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type'  => 'application/json',
                'Accept'        => $stream ? 'text/event-stream' : 'application/json',
            ];

            // Payload
            $payload = [
                'model' => $model,
                'reasoning_effort' => $reasoningEffort,
                'messages' => $messages,
                'max_tokens' => $maxTokens,
                'temperature' => $temperature,
                'top_p' => $topP,
                'stream' => $stream,
            ];

            // STREAM MODE
            if ($stream) {
                return response()->stream(function () use ($invokeUrl, $headers, $payload) {

                    $response = Http::withHeaders($headers)
                        ->withOptions(['stream' => true])
                        ->post($invokeUrl, $payload);

                    $body = $response->getBody();

                    while (!$body->eof()) {
                        $chunk = $body->read(1024);

                        if (!empty($chunk)) {
                            echo $chunk;
                            ob_flush();
                            flush();
                        }
                    }

                }, 200, [
                    'Content-Type'  => 'text/event-stream',
                    'Cache-Control' => 'no-cache',
                    'Connection'    => 'keep-alive',
                    'X-Accel-Buffering' => 'no',
                ]);
            }

            // NORMAL JSON MODE
            $response = Http::withHeaders($headers)->post($invokeUrl, $payload);

            if (!$response->successful()) {
                return response()->json([
                    'success' => false,
                    'message' => 'NVIDIA API request failed',
                    'error'   => $response->body(),
                ], $response->status());
            }

            return response()->json([
                'success' => true,
                'message' => 'AI response generated successfully',
                'data' => $response->json(),
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to generate AI response',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }

    public function createTestTable(Request $request): JsonResponse
    {
        try {
            // Validate request
            $prompt = $request->input('prompt');
            if (empty($prompt)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Prompt is required',
                ], 422);
            }

            // NVIDIA API configuration
            $apiKey = env('NVIDIA_API_KEY', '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');
            $invokeUrl = env('NVIDIA_INVOKE_URL', 'https://integrate.api.nvidia.com/v1/chat/completions');

            // AI prompt to extract names
            $aiPrompt = "You are a name extraction expert. Extract the first name and last name from this text: '{$prompt}'. 

IMPORTANT: Return ONLY a valid JSON object with exactly this format:
{\"first_name\": \"John\", \"last_name\": \"Doe\"}

Rules:
- If first name is not found, use null: \"first_name\": null
- If last name is not found, use null: \"last_name\": null
- Return ONLY the JSON, no other text or explanations
- Do not include markdown formatting or code blocks

Examples:
Input: 'My name is John Smith' -> {\"first_name\": \"John\", \"last_name\": \"Smith\"}
Input: 'I am Mary' -> {\"first_name\": \"Mary\", \"last_name\": null}
Input: 'No names here' -> {\"first_name\": null, \"last_name\": null}

Now process: '{$prompt}'";

            // Prepare AI request
            $headers = [
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type'  => 'application/json',
                'Accept'        => 'application/json',
            ];

            $payload = [
                'model' => 'mistralai/mistral-small-4-119b-2603',
                'messages' => [
                    [
                        'role' => 'user',
                        'content' => $aiPrompt
                    ]
                ],
                'max_tokens' => 500,
                'temperature' => 0.1,
                'top_p' => 1.00,
                'stream' => false,
            ];

            // Call NVIDIA API with retry logic
            $maxRetries = 3;
            $response = null;
            $lastError = null;

            for ($attempt = 1; $attempt <= $maxRetries; $attempt++) {
                try {
                    $response = Http::withHeaders($headers)->post($invokeUrl, $payload);
                    
                    if ($response->successful()) {
                        break; // Success, exit retry loop
                    } else {
                        $lastError = $response->body();
                        if ($attempt < $maxRetries) {
                            // Wait before retry (exponential backoff)
                            usleep(100000 * pow(2, $attempt - 1)); // 100ms, 200ms, 400ms
                        }
                    }
                } catch (\Exception $e) {
                    $lastError = $e->getMessage();
                    if ($attempt < $maxRetries) {
                        usleep(100000 * pow(2, $attempt - 1));
                    }
                }
            }

            if (!$response || !$response->successful()) {
                // Fallback to simple regex-based name extraction
                $fallbackResult = $this->extractNamesWithRegex($prompt);
                
                if ($fallbackResult['success']) {
                    // Store fallback result in database
                    $fullName = trim($fallbackResult['first_name'] . ' ' . $fallbackResult['last_name']);
                    DB::table('ais')->insert([
                        'sample' => json_encode([
                            'original_prompt' => $prompt,
                            'first_name' => $fallbackResult['first_name'],
                            'last_name' => $fallbackResult['last_name'],
                            'full_name' => $fullName,
                            'method' => 'regex_fallback',
                            'error' => $lastError
                        ]),
                        'created_at' => now(),
                        'updated_at' => now(),
                    ]);

                    return response()->json([
                        'success' => true,
                        'message' => 'Names extracted using fallback method',
                        'data' => [
                            'first_name' => $fallbackResult['first_name'],
                            'last_name' => $fallbackResult['last_name'],
                            'original_prompt' => $prompt,
                            'method' => 'regex_fallback'
                        ]
                    ]);
                }

                return response()->json([
                    'success' => false,
                    'message' => 'AI service unavailable and fallback extraction failed',
                    'error' => $lastError,
                    'fallback_result' => $fallbackResult
                ], 500);
            }

            // Extract AI response
            $aiResponse = $response->json();
            $choice = $aiResponse['choices'][0] ?? [];
            $content = $choice['message']['content'] ?? '';
            $reasoning = $choice['message']['reasoning'] ?? '';

            // If content is null, try to extract from reasoning
            if (empty($content) && !empty($reasoning)) {
                $content = $reasoning;
            }

            if (empty($content)) {
                return response()->json([
                    'success' => false,
                    'message' => 'AI returned empty response',
                    'ai_response' => $aiResponse,
                ], 500);
            }

            // Clean the content and extract JSON
            $content = trim($content);
            
            // Try to extract JSON from the content
            $jsonStart = strpos($content, '{');
            $jsonEnd = strrpos($content, '}');
            
            if ($jsonStart !== false && $jsonEnd !== false && $jsonEnd > $jsonStart) {
                $jsonStr = substr($content, $jsonStart, $jsonEnd - $jsonStart + 1);
                $nameData = json_decode($jsonStr, true);
            } else {
                $nameData = json_decode($content, true);
            }

            if (!$nameData || !isset($nameData['first_name']) || !isset($nameData['last_name'])) {
                return response()->json([
                    'success' => false,
                    'message' => 'Failed to extract names from AI response',
                    'ai_response' => $content,
                    'parsed_data' => $nameData,
                ], 500);
            }

            // Store in database
            $fullName = trim($nameData['first_name'] . ' ' . $nameData['last_name']);
            $record = DB::table('ais')->insert([
                'sample' => json_encode([
                    'original_prompt' => $prompt,
                    'first_name' => $nameData['first_name'],
                    'last_name' => $nameData['last_name'],
                    'full_name' => $fullName,
                    'ai_response' => $content
                ]),
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Names extracted and stored successfully',
                'data' => [
                    'first_name' => $nameData['first_name'],
                    'last_name' => $nameData['last_name'],
                    'original_prompt' => $prompt,
                ]
            ]);

        } catch (\Throwable $e) {
            return response()->json([
                'success' => false,
                'message' => 'Failed to process request',
                'error' => config('app.debug') ? $e->getMessage() : 'Internal server error',
            ], 500);
        }
    }

    /**
     * Fallback method to extract names using regex patterns
     */
    private function extractNamesWithRegex(string $prompt): array
    {
        try {
            // Common name patterns
            $patterns = [
                // "My name is John Smith"
                '/(?:my name is|i am|i\'m)\s+([A-Z][a-z]+)\s+([A-Z][a-z]+)/i',
                // "John Smith" - capitalized words
                '/\b([A-Z][a-z]+)\s+([A-Z][a-z]+)\b/',
                // "I'm John Smith"
                '/i\'?m\s+([A-Z][a-z]+)\s+([A-Z][a-z]+)/i',
                // "This is John Smith"
                '/(?:this is|here is)\s+([A-Z][a-z]+)\s+([A-Z][a-z]+)/i',
            ];

            foreach ($patterns as $pattern) {
                if (preg_match($pattern, $prompt, $matches)) {
                    return [
                        'success' => true,
                        'first_name' => ucfirst(strtolower($matches[1] ?? '')),
                        'last_name' => ucfirst(strtolower($matches[2] ?? '')),
                    ];
                }
            }

            // Try single name extraction
            if (preg_match('/\b([A-Z][a-z]+)\s+([A-Z][a-z]+)\b/', $prompt, $matches)) {
                return [
                    'success' => true,
                    'first_name' => ucfirst(strtolower($matches[1] ?? '')),
                    'last_name' => ucfirst(strtolower($matches[2] ?? '')),
                ];
            }

            return [
                'success' => false,
                'first_name' => null,
                'last_name' => null,
                'message' => 'No names found in text'
            ];

        } catch (\Exception $e) {
            return [
                'success' => false,
                'first_name' => null,
                'last_name' => null,
                'message' => 'Regex extraction failed: ' . $e->getMessage()
            ];
        }
    }
}