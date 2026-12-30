<?php

namespace App\Http\Controllers;

use App\Services\TradeAiService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AiAssistantController extends Controller
{
    public function __construct(private readonly TradeAiService $aiService) {}

    public function index(): View
    {
        $quickPrompts = [
            'Berapa nilai ekspor Indonesia ke Jepang pada 2024?',
            'Produk apa yang pertumbuhan ekspornya tertinggi?',
            'Apakah terdapat perbedaan nilai antar-sumber?',
            'Bagaimana neraca perdagangan Indonesia?',
            'Tampilkan riwayat perubahan nilai HS 1511 China 2024',
            'Berapa nilai ekspor Indonesia ke Mars pada 2024?',
            'Bagaimana prediksi cuaca di Jakarta besok?',
        ];

        $providerMode = env('GEMINI_API_KEY')
            ? 'Gemini 2.0 Flash + SQL Verification Guard'
            : (env('OPENAI_API_KEY') ? 'OpenAI GPT-4o-mini + SQL Verification Guard' : 'Deterministic SQL-Grounded Engine (Zero Hallucination)');

        return view('ai-assistant.index', compact('quickPrompts', 'providerMode'));
    }

    public function ask(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'question' => ['required', 'string', 'max:500'],
        ]);

        $response = $this->aiService->ask($validated['question']);

        return response()->json($response);
    }
}
