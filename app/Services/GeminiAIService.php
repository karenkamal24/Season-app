<?php

namespace App\Services;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Cache;
use Illuminate\Http\Client\ConnectionException;
use Exception;

class GeminiAIService
{
    protected string $apiKey;
    protected string $apiUrl;
    protected string $model;

    public function __construct()
    {
        $this->apiKey = config('services.gemini.api_key');
        $this->model = config('services.gemini.model', 'gemini-2.0-flash-exp');
        $this->apiUrl = "https://generativelanguage.googleapis.com/v1beta/models/{$this->model}:generateContent";
    }

    public static function redact(string $message): string
    {
        $message = preg_replace('/\bkey=[^&\s"\x27]+/i', 'key=REDACTED', $message);

        return preg_replace('/AIza[A-Za-z0-9_-]+/', 'REDACTED', $message);
    }

    /**
     * Generate content using Gemini AI
     *
     * @param string $prompt
     * @param array $config
     * @return array
     * @throws Exception
     */
    public function generateContent(string $prompt, array $config = [], ?int $timeoutSeconds = null): array
    {
        $startTime = microtime(true);

            $request = Http::timeout($timeoutSeconds ?? 60);
            if ($timeoutSeconds !== null) {
                $request = $request->connectTimeout($timeoutSeconds);
            } else {
                $request = $request->retry(3, 2000, function ($exception, $request) {
                    // retry بس لو connection error أو server error (5xx)
                    // مش لو API key غلط أو prompt مشكلة (4xx)
                    if ($exception instanceof ConnectionException) {
                        Log::warning('Gemini connection error, retrying...', [
                            'message' => $this->redact($exception->getMessage()),
                        ]);
                        return true;
                    }

                    if (method_exists($exception, 'response') && $exception->response) {
                        $status = $exception->response->status();
                        if ($status >= 500) {
                            Log::warning('Gemini server error, retrying...', [
                                'status' => $status,
                            ]);
                            return true;
                        }
                        // 429 = rate limit، استنى أكتر
                        if ($status === 429) {
                            Log::warning('Gemini rate limit hit, retrying after delay...');
                            sleep(3);
                            return true;
                        }
                    }

                    return false;
                });
            }

            $response = $request->withHeaders(['x-goog-api-key' => $this->apiKey])->post($this->apiUrl, [
                    'contents' => [
                        [
                            'parts' => [
                                ['text' => $prompt]
                            ]
                        ]
                    ],
                    'generationConfig' => array_merge([
                        'temperature' => 0.7,
                        'topK' => 40,
                        'topP' => 0.95,
                        'maxOutputTokens' => 2048,
                        'responseMimeType' => 'application/json',
                    ], $config),
                    'safetySettings' => [
                        [
                            'category' => 'HARM_CATEGORY_HARASSMENT',
                            'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
                        ],
                        [
                            'category' => 'HARM_CATEGORY_HATE_SPEECH',
                            'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
                        ],
                        [
                            'category' => 'HARM_CATEGORY_SEXUALLY_EXPLICIT',
                            'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
                        ],
                        [
                            'category' => 'HARM_CATEGORY_DANGEROUS_CONTENT',
                            'threshold' => 'BLOCK_MEDIUM_AND_ABOVE'
                        ],
                    ]
                ]);

            if (!$response->successful()) {
                throw new Exception('Gemini API request failed (' . $response->status() . '): ' . $this->redact($response->body()));
            }

            $data = $response->json();

            if (empty($data['candidates'])) {
                throw new Exception('Gemini API returned no candidates');
            }

            $candidate = $data['candidates'][0];

            $finishReason = $candidate['finishReason'] ?? 'UNKNOWN';
            if ($finishReason === 'MAX_TOKENS') {
                Log::warning('Gemini response truncated due to MAX_TOKENS', [
                    'prompt_length' => strlen($prompt),
                    'finish_reason' => $finishReason,
                ]);
            }

            $processingTime = (int)((microtime(true) - $startTime) * 1000);

            return [
                'text' => $candidate['content']['parts'][0]['text'] ?? '',
                'processing_time_ms' => $processingTime,
                'finish_reason' => $finishReason,
                'safety_ratings' => $candidate['safetyRatings'] ?? [],
            ];

    }

    /**
     * Extract JSON from AI response
     *
     * @param string $text
     * @return array
     * @throws Exception
     */
    public function extractJson(string $text): array
    {
        if (preg_match('/```json\s*([\s\S]*?)\s*```/i', $text, $matches)) {
            $jsonText = $matches[1];
        } elseif (preg_match('/```\s*([\s\S]*?)\s*```/', $text, $matches)) {
            $jsonText = $matches[1];
        } else {
            $jsonText = $text;
        }

        $jsonText = trim($jsonText);
        $jsonText = $this->fixTruncatedJson($jsonText);

        $decoded = json_decode($jsonText, true);

        if ($decoded === null) {
            throw new Exception('Failed to parse JSON from AI response: ' . json_last_error_msg());
        }

        return $decoded;
    }

    /**
     * Fix truncated JSON by removing incomplete last element and closing brackets
     *
     * @param string $json
     * @return string
     */
    private function fixTruncatedJson(string $json): string
    {
        if (json_decode($json, true) !== null) {
            return $json;
        }

        if (str_starts_with($json, '[')) {
            $lastComplete = strrpos($json, '},');
            if ($lastComplete !== false) {
                $fixed = substr($json, 0, $lastComplete + 1) . ']';
                if (json_decode($fixed, true) !== null) {
                    return $fixed;
                }
            }

            $lastBrace = strrpos($json, '}');
            if ($lastBrace !== false) {
                $fixed = substr($json, 0, $lastBrace + 1) . ']';
                if (json_decode($fixed, true) !== null) {
                    return $fixed;
                }
            }

            $fixed = preg_replace('/,?\s*\{[^}]*$/', '', $json);
            $fixed = rtrim($fixed) . ']';
            if (json_decode($fixed, true) !== null) {
                return $fixed;
            }
        }

        if (str_starts_with($json, '{')) {
            $fixed = preg_replace('/,?\s*"[^"]*":\s*"[^"]*$/', '', $json);
            $fixed = rtrim($fixed) . '}';
            if (json_decode($fixed, true) !== null) {
                return $fixed;
            }

            $fixed = preg_replace('/,?\s*"[^"]*":\s*\[[^\]]*$/', '', $json);
            $fixed = rtrim($fixed) . '}';
            if (json_decode($fixed, true) !== null) {
                return $fixed;
            }

            $lastBrace = strrpos($json, '}');
            if ($lastBrace !== false) {
                $fixed = substr($json, 0, $lastBrace + 1) . '}';
                if (json_decode($fixed, true) !== null) {
                    return $fixed;
                }
            }
        }

        return $json;
    }

    /**
     * Analyze bag with Gemini AI
     *
     * @param array $bagData
     * @return array
     * @throws Exception
     */
    public function analyzeBag(array $bagData): array
    {
        $prompt = $this->buildAnalysisPrompt($bagData);

        $maxAttempts = 2;
        $attempt = 0;

        do {
            $attempt++;

            try {
                $response = $this->generateContent($prompt, [
                    'maxOutputTokens' => 8192,
                    'temperature' => 0.2,
                ], 60);

                // لو الرد اتقطع
                if ($response['finish_reason'] === 'MAX_TOKENS') {
                    throw new \Exception('Response truncated');
                }

                $analysis = $this->extractJson($response['text']);

                // validation بسيط
                if (!is_array($analysis) || !isset($analysis['analysis_id'])) {
                    throw new \Exception('Invalid analysis structure');
                }

                // metadata
                $analysis['metadata'] = array_merge($analysis['metadata'] ?? [], [
                    'analyzed_at' => now()->toIso8601String(),
                    'ai_model' => $this->model,
                    'processing_time_ms' => $response['processing_time_ms'] ?? null,
                    'finish_reason' => $response['finish_reason'] ?? null,
                ]);

                return $analysis; // ✅ نجاح

            } catch (\Exception $e) {

                Log::warning("Analyze attempt {$attempt} failed", [
                    'error' => $this->redact($e->getMessage()),
                ]);

                if ($attempt >= $maxAttempts) {
                    throw $e; // ❌ يقع بعد محاولتين
                }

                sleep(1);
            }

        } while ($attempt < $maxAttempts);
    }

    /**
     * Build analysis prompt for bag
     *
     * @param array $bagData
     * @return string
     */
    protected function buildAnalysisPrompt(array $bagData): string
    {
        $tripDetails = $bagData['tripDetails'] ?? [];
        $items = $bagData['items'] ?? [];
        $totalWeight = $bagData['totalWeight'] ?? 0;

        $itemsList = collect($items)->map(function ($item) {
            $essential = ($item['essential'] ?? false) ? '[ضروري]' : '';
            return "- [{$item['id']}] {$item['name']} × {$item['quantity']} ({$item['weight']} كجم) - {$item['category']} {$essential}";
        })->join("\n");

        return <<<PROMPT
أنت مساعد ذكي لتنظيم الحقائب بجميع أنواعها. حلل الحقيبة وأعد JSON فقط بدون أي نص إضافي.

نوع الحقيبة: {$tripDetails['type']} - {$tripDetails['duration']} أيام - {$tripDetails['destination']} - {$tripDetails['departureDate']}
وزن: {$totalWeight}/{$tripDetails['maxWeight']} كجم

الأغراض الحالية:
{$itemsList}

القواعد:
- راعي نوع الرحلة والمدة والمناخ
- اقترح بدائل أخف وزناً
- لا تحذف أغراض ضرورية
- رحلة عمل تحتاج ملابس رسمية
- اكتب جميع النصوص بالعربية الفصحى، ولا تذكر السفر إذا كان نوع الحقيبة لا يتعلق به (مثل الجيم)
- missing_items قائمة شاملة ونهائية: اذكر كل الأغراض الناقصة المناسبة لنوع الحقيبة ومدتها دفعة واحدة، بعد مراجعة كل الفئات (ملابس، أحذية، مستندات، أدوية وعناية، إلكترونيات، نظافة شخصية، أغراض خاصة بالنشاط)
- لا تقترح في missing_items غرضًا موجودًا في الأغراض الحالية
- item_id_in_bag هو المعرّف المكتوب بين قوسين مربعين بجانب الغرض، انسخه كما هو

أعد JSON بهذه المفاتيح فقط:
- analysis_id: معرف فريد
- missing_items: [{id, name, weight, reason, priority(high/medium/low), category}]
- extra_items: [{id, item_id_in_bag, name, reason, weight_saved}]
- weight_optimization: {current_weight, suggested_weight, weight_saved, impact_level, percentage_saved, suggestions}
- additional_suggestions: [{id, category, title, description, priority}]
- smart_alert: {alert_id, time_remaining, time_remaining_minutes, message, action, severity, icon}
- metadata: {confidence_score}
PROMPT;
    }

    /**
     * Generate packing categories using Gemini AI
     *
     * @param string $language Language code (ar/en)
     * @return array
     * @throws Exception
     */
    public function generatePackingCategories(string $language = 'ar'): array
    {
        $cacheKey = 'packing_categories_' . $language;

        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        $categories = $this->generatePackingCategoriesFresh($language, null);

        Cache::put($cacheKey, $categories, 60 * 60 * 24 * 7);

        return $categories;
    }

    public function generatePackingCategoriesFresh(string $language = 'ar', ?int $timeoutSeconds = 15): array
    {
        $response = $this->generateContent($this->buildCategoriesPrompt($language), [
            'maxOutputTokens' => 1024,
            'temperature' => 0.3,
        ], $timeoutSeconds);

        $categories = $this->extractJson($response['text']);
        $categories = $categories['categories'] ?? $categories;

        if (!is_array($categories) || !array_is_list($categories) || $categories === []) {
            throw new Exception('Invalid categories response from AI');
        }

        foreach ($categories as $category) {
            if (!is_array($category) || !isset($category['name']) || !is_string($category['name']) || trim($category['name']) === '') {
                throw new Exception('Invalid category in AI response');
            }
        }

        return $categories;
    }

    /**
     * Suggest items for a category using Gemini AI
     *
     * @param string $category Category name
     * @param string $language Language code (ar/en)
     * @return array
     * @throws Exception
     */
    public function suggestItemsForCategory(string $category, string $language = 'ar'): array
    {
        $cacheKey = 'category_items_' . md5($category . $language);

        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        $prompt = $this->buildItemsPrompt($category, $language);

        $response = $this->generateContent($prompt, [
            'maxOutputTokens' => 2048,
            'temperature' => 0.4,
        ], 15);

        $items = $this->extractJson($response['text']);

        if (!is_array($items)) {
            throw new Exception('Invalid response format from AI');
        }

        if (isset($items['items'])) {
            $items = $items['items'];
        }

        if (!isset($items[0])) {
            foreach ($items as $value) {
                if (is_array($value) && isset($value[0])) {
                    $items = $value;
                    break;
                }
            }
        }

        $items = collect($items)->filter(function ($item) {
            return isset($item['name']) && isset($item['weight']);
        })->values()->toArray();

        if (empty($items)) {
            throw new Exception('AI returned no valid items for category: ' . $category);
        }

        Cache::put($cacheKey, $items, 60 * 60 * 24 * 7);

        return $items;
    }

    /**
     * Resolve built-in fallback packing categories for the given language.
     */
    public function resolveFallbackCategories(string $language = 'ar'): array
    {
        return array_map(function (array $category) use ($language): array {
            $category['name'] = $language === 'ar' ? $category['name_ar'] : $category['name'];
            return $category;
        }, config('smart_bag_ai.fallback_categories', []));
    }

    /**
     * Resolve built-in fallback items (weights in grams) for a category name.
     */
    public function resolveFallbackItems(string $category, string $language = 'ar'): array
    {
        $lang = $language === 'en' ? 'en' : 'ar';
        $normalized = mb_strtolower(trim($category));
        $buckets = config('smart_bag_ai.fallback_items', []);

        $keywordMap = [
            'clothing' => ['cloth', 'wear', 'shirt', 'shoe', 'ملابس', 'أحذية', 'احذية', 'لبس', 'حذاء'],
            'electronics' => ['electr', 'device', 'charg', 'tech', 'إلكترون', 'الكترون', 'أجهزة', 'اجهزة', 'شاحن', 'شواحن'],
            'documents' => ['doc', 'paper', 'ticket', 'passport', 'مستند', 'وثائق', 'تذاكر', 'جواز'],
            'medical' => ['med', 'health', 'first aid', 'pharma', 'دواء', 'أدوية', 'ادوية', 'إسعاف', 'اسعاف', 'طب'],
            'personal_care' => ['care', 'toiletr', 'hygien', 'عناية', 'نظافة', 'شخصية', 'استحمام'],
        ];

        $matchedBucket = 'default';
        foreach ($keywordMap as $bucket => $keywords) {
            foreach ($keywords as $keyword) {
                if (str_contains($normalized, $keyword)) {
                    $matchedBucket = $bucket;
                    break 2;
                }
            }
        }

        return $buckets[$matchedBucket][$lang] ?? $buckets['default'][$lang] ?? [];
    }

    /**
     * Build prompt for generating packing categories
     *
     * @param string $language Language code (ar/en)
     * @return string
     */
    protected function buildCategoriesPrompt(string $language): string
    {
        if ($language === 'en') {
            return <<<PROMPT
Generate 8-10 essential packing categories for travel.
Respond in English language.
Return as JSON array: [{"name": "category_name"}]

Example format:
[
  {"name": "Clothing"},
  {"name": "Toiletries"},
  {"name": "Electronics"},
  {"name": "Documents"},
  {"name": "Medications"},
  {"name": "Accessories"},
  {"name": "Food & Snacks"},
  {"name": "Entertainment"}
]

Return ONLY valid JSON array, no additional text.
PROMPT;
        } else {
            return <<<PROMPT
قم بتوليد 8-10 فئات أساسية لتعبئة الحقائب للسفر.
الرد باللغة العربية.
قم بإرجاع مصفوفة JSON: [{"name": "اسم_الفئة"}]

مثال على التنسيق:
[
  {"name": "الملابس"},
  {"name": "مستلزمات النظافة"},
  {"name": "الإلكترونيات"},
  {"name": "المستندات"},
  {"name": "الأدوية"},
  {"name": "الإكسسوارات"},
  {"name": "الطعام والوجبات الخفيفة"},
  {"name": "الترفيه"}
]

قم بإرجاع مصفوفة JSON صالحة فقط، بدون أي نص إضافي.
PROMPT;
        }
    }

    /**
     * Build prompt for suggesting items for a category
     *
     * @param string $category Category name
     * @param string $language Language code (ar/en)
     * @return string
     */
    protected function buildItemsPrompt(string $category, string $language): string
    {
        if ($language === 'en') {
            return <<<PROMPT
Suggest 10-15 essential items for '{$category}' category when packing for travel.
For each item provide estimated weight in grams.
Respond in English language.
Return as JSON: [{"name": "item_name", "weight": weight_in_grams}]

Example format:
[
  {"name": "T-Shirt", "weight": 150},
  {"name": "Jeans", "weight": 500},
  {"name": "Underwear", "weight": 50},
  {"name": "Socks", "weight": 40}
]

Important:
- Weight should be in grams (not kilograms)
- Provide realistic weight estimates
- Focus on essential travel items
- Return ONLY valid JSON array, no additional text
PROMPT;
        } else {
            return <<<PROMPT
اقترح 10-15 عنصراً أساسياً لفئة '{$category}' عند تعبئة الحقائب للسفر.
لكل عنصر، قدم الوزن المقدر بالجرام.
الرد باللغة العربية.
قم بإرجاع JSON: [{"name": "اسم_العنصر", "weight": الوزن_بالجرام}]

مثال على التنسيق:
[
  {"name": "قميص", "weight": 150},
  {"name": "بنطال", "weight": 500},
  {"name": "ملابس داخلية", "weight": 50},
  {"name": "جوارب", "weight": 40}
]

مهم:
- الوزن يجب أن يكون بالجرام (وليس بالكيلوجرام)
- قدم تقديرات وزن واقعية
- ركز على العناصر الأساسية للسفر
- قم بإرجاع مصفوفة JSON صالحة فقط، بدون أي نص إضافي
PROMPT;
        }
    }

    /**
     * Estimate weight for a custom item using Gemini AI
     *
     * @param string $itemName Item name
     * @param string $language Language code (ar/en)
     * @return float Estimated weight in kilograms
     * @throws Exception
     */
    public function estimateItemWeight(string $itemName, string $language = 'ar'): float
    {
        $cacheKey = 'item_weight_' . md5($itemName . $language);

        if ($cached = Cache::get($cacheKey)) {
            return $cached;
        }

        $prompt = $this->buildWeightEstimationPrompt($itemName, $language);

        $response = $this->generateContent($prompt, [
            'maxOutputTokens' => 256,
            'temperature' => 0.2,
        ], 10);

        $result = $this->extractJson($response['text']);

        $weight = null;
        if (isset($result['weight'])) {
            $weight = (float) $result['weight'];
        } elseif (isset($result['weight_kg'])) {
            $weight = (float) $result['weight_kg'];
        } elseif (is_numeric($result)) {
            $weight = (float) $result;
        } else {
            throw new Exception('Invalid weight format from AI response');
        }

        if ($weight > 1000) {
            $weight = $weight / 1000;
        }

        if ($weight < 0.001 || $weight > 100) {
            throw new Exception('Weight estimate out of reasonable range');
        }

        $weight = round($weight, 3);

        Cache::put($cacheKey, $weight, 60 * 60 * 24 * 7);

        return $weight;
    }

    /**
     * Build prompt for estimating item weight
     *
     * @param string $itemName Item name
     * @param string $language Language code (ar/en)
     * @return string
     */
    protected function buildWeightEstimationPrompt(string $itemName, string $language): string
    {
        if ($language === 'en') {
            return <<<PROMPT
Estimate the weight of the following travel item: "{$itemName}"

Provide a realistic weight estimate in kilograms (kg) for this item when packed for travel.
Consider:
- Typical size and material
- Standard travel version of this item
- Average weight for common travel items

Respond with ONLY a JSON object in this format:
{
  "weight": weight_in_kg,
  "unit": "kg",
  "confidence": "high|medium|low"
}

Example:
{
  "weight": 0.5,
  "unit": "kg",
  "confidence": "high"
}

Important:
- Weight must be in kilograms (not grams)
- Provide realistic estimates (typically 0.01 to 50 kg for travel items)
- Return ONLY valid JSON, no additional text
PROMPT;
        } else {
            return <<<PROMPT
قدر وزن العنصر التالي للسفر: "{$itemName}"

قدم تقديراً واقعياً للوزن بالكيلوجرام (kg) لهذا العنصر عند تعبئته للسفر.
راعي:
- الحجم النموذجي والمادة
- النسخة القياسية للسفر من هذا العنصر
- الوزن المتوسط للعناصر الشائعة للسفر

قم بالرد بـ JSON فقط بالتنسيق التالي:
{
  "weight": الوزن_بالكيلوجرام,
  "unit": "kg",
  "confidence": "high|medium|low"
}

مثال:
{
  "weight": 0.5,
  "unit": "kg",
  "confidence": "high"
}

مهم:
- الوزن يجب أن يكون بالكيلوجرام (وليس بالجرام)
- قدم تقديرات واقعية (عادة من 0.01 إلى 50 كجم للعناصر السفر)
- قم بإرجاع JSON صالح فقط، بدون أي نص إضافي
PROMPT;
        }
    }
}
