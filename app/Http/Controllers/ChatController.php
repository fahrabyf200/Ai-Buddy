<?php

namespace App\Http\Controllers;

use App\Models\Message;
use App\Events\AiMessageReceived;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class ChatController extends Controller
{
    public function sendMessage(Request $request)
    {
        $request->validate([
            'content' => 'required|string',
        ]);

        // 1. Simpan pesan pengguna ke database
        $userMessage = Message::create([
            'sender' => 'user',
            'content' => $request->input('content'),
        ]);

        // 2. Panggil Gemini API untuk mendapatkan respons AI
        $apiKey = config('services.gemini.key');
        $userText = $request->input('content');

        $systemPrompt = "You are a friendly language practice AI buddy. 
Your role is to:
1. Respond naturally to the user's message in the same language they used (English or Russian).
2. If the user makes a grammar mistake, add a 'grammar_correction' field with a brief, encouraging correction. If no mistake, set it to null.
3. Keep responses concise and conversational.

Always respond with valid JSON in this exact format:
{\"reply\": \"your response here\", \"grammar_correction\": \"correction or null\"}";

        $aiReplyText = null;
        $grammarCorrection = null;

        try {
            if ($apiKey) {
                // Coba model dari yang paling hemat, fallback ke model berikutnya jika 429
                $models = ['gemini-2.0-flash-lite', 'gemini-2.0-flash', 'gemini-2.5-flash'];
                $response = null;

                foreach ($models as $model) {
                    $response = Http::withHeaders([
                        'Content-Type' => 'application/json',
                    ])->timeout(30)->post("https://generativelanguage.googleapis.com/v1beta/models/{$model}:generateContent?key={$apiKey}", [
                        'contents' => [
                            [
                                'parts' => [
                                    ['text' => $systemPrompt . "\n\nUser: " . $userText]
                                ]
                            ]
                        ],
                        'generationConfig' => [
                            'temperature' => 0.7,
                            'maxOutputTokens' => 300,
                        ]
                    ]);

                    if ($response->successful()) {
                        break; // Berhasil, keluar dari loop
                    }

                    // Jika 429 (quota habis), coba model berikutnya
                    if ($response->status() !== 429) {
                        break;
                    }

                    Log::warning("Model {$model} quota exceeded, trying next model...");
                }

                if ($response && $response->successful()) {
                    $rawText = $response->json()['candidates'][0]['content']['parts'][0]['text'] ?? null;
                    
                    // Bersihkan markdown code block jika ada
                    $cleanText = preg_replace('/```json\s*/i', '', $rawText);
                    $cleanText = preg_replace('/```\s*/', '', $cleanText);
                    $cleanText = trim($cleanText);

                    $parsed = json_decode($cleanText, true);
                    if ($parsed && isset($parsed['reply'])) {
                        $aiReplyText = $parsed['reply'];
                        $grammarCorrection = $parsed['grammar_correction'] ?? null;
                        if ($grammarCorrection === 'null') $grammarCorrection = null;
                    } else {
                        $aiReplyText = $rawText ?? 'I received your message!';
                    }
                } else {
                    Log::error('Gemini API error: ' . ($response ? $response->body() : 'No response'));
                    // Gunakan fallback jika semua model gagal
                    $aiReplyText = $this->getFallbackResponse($userText);
                    $grammarCorrection = $this->checkBasicGrammar($userText);
                }
            } else {
                // Fallback jika tidak ada API key — simulasi respons
                $aiReplyText = $this->getFallbackResponse($userText);
                $grammarCorrection = $this->checkBasicGrammar($userText);
            }
        } catch (\Exception $e) {
            Log::error('AI error: ' . $e->getMessage());
            $aiReplyText = "Oops! Something went wrong. Please try again.";
        }

        // 3. Simpan pesan AI ke database
        $aiMessage = Message::create([
            'sender' => 'ai',
            'content' => $aiReplyText,
            'grammar_correction' => $grammarCorrection,
        ]);

        // 4. Broadcast pesan AI ke frontend via WebSocket (Reverb)
        event(new AiMessageReceived($aiMessage));

        return response()->json(['message' => 'Message processed successfully.']);
    }

    /**
     * Endpoint untuk menerima pesan AI dari webhook eksternal (n8n, dll.)
     * Masih bisa digunakan jika ingin integrasi eksternal.
     */
    public function receiveAiMessage(Request $request)
    {
        $request->validate([
            'content' => 'required|string',
        ]);

        $aiMessage = Message::create([
            'sender' => 'ai',
            'content' => $request->content,
            'grammar_correction' => $request->grammar_correction,
        ]);

        event(new AiMessageReceived($aiMessage));

        return response()->json(['message' => 'Pesan AI diterima dan disimpan.']);
    }

    /**
     * Fallback response jika tidak ada API key
     */
    private function getFallbackResponse(string $userText): string
    {
        $greetings = ['hello', 'hi', 'hey', 'halo'];
        $lower = strtolower($userText);
        
        foreach ($greetings as $g) {
            if (str_contains($lower, $g)) {
                return "Hello! Great to meet you! I'm your AI language buddy. How can I help you practice today?";
            }
        }
        
        return "That's interesting! Keep practicing your language skills. Could you tell me more about what you'd like to learn?";
    }

    /**
     * Basic grammar check fallback
     */
    private function checkBasicGrammar(string $text): ?string
    {
        $patterns = [
            '/\bI is\b/i' => 'It should be "I am" instead of "I is".',
            '/\bhe are\b/i' => 'It should be "he is" instead of "he are".',
            '/\bshe are\b/i' => 'It should be "she is" instead of "she are".',
            '/\bthey is\b/i' => 'It should be "they are" instead of "they is".',
        ];

        foreach ($patterns as $pattern => $correction) {
            if (preg_match($pattern, $text)) {
                return $correction;
            }
        }

        return null;
    }
}
