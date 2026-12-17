<?php

namespace App\Http\Controllers\Chatbot;

use App\Http\Controllers\Controller;
use App\Models\pragati\Order;
use App\Models\pragati\InsurancePackage;
use App\Models\pragati\Claim;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\DB;

class ChatbotController extends Controller
{
    public function index()
    {
        return view('chatbot.ai-chatbot');
    }

    public function chat(Request $request)
    {
        $request->validate([
            'message' => 'nullable|string|max:2000',
            'image'   => 'nullable|image|mimes:jpeg,png,jpg,webp|max:5120',
        ]);

        $message = $this->normalizeDigits(trim((string)$request->input('message', '')));
        $user = Auth::user();

        if (!$user) {
            return response()->json(['reply' => 'Please login first to file a claim or purchase a policy.']);
        }

        if ($message === '' && !$request->hasFile('image')) {
            return response()->json(['reply' => 'Please type a message or attach an image.']);
        }

        $imageDataUrl = null;
        if ($request->hasFile('image')) {
            $file = $request->file('image');
            $mime = $file->getMimeType() ?: 'image/jpeg';
            $imageDataUrl = 'data:' . $mime . ';base64,' . base64_encode(file_get_contents($file->getRealPath()));
        }

        // Build user & package context first for AI-First Function Calling
        $orders = Order::where('user_id', $user->id)
            ->with('package')
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $claims = Claim::where('user_id', $user->id)
            ->with(['package', 'order'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        $ordersInfo = $orders->map(function ($order) {
            $claimed = (float)Claim::where('order_id', $order->id)->where('status', '!=', 'rejected')->sum('claim_amount');
            $coverage = (float)$order->package->coverage_amount;
            $remaining = max(0, $coverage - $claimed);
            return "Order #{$order->id}: {$order->package->name} | Policy: {$order->policy_number} | Status: {$order->status} | Coverage: ৳{$coverage} | Claimed: ৳{$claimed} | Remaining: ৳{$remaining}";
        })->implode("\n");

        $claimsInfo = $claims->map(function ($claim) {
            return "Claim #{$claim->claim_number}: {$claim->package->name} | Amount: ৳{$claim->claim_amount} | Status: {$claim->status}";
        })->implode("\n");

        $userContext = "User ID: {$user->id}, Name: {$user->name}, Email: {$user->email}\n\nYOUR POLICIES:\n" . ($ordersInfo ?: "No policies yet.") . "\n\nYOUR CLAIMS:\n" . ($claimsInfo ?: "No claims yet.") . "\n\nUser asks in Bengali, Banglish, or English. Respond in the same language.";

        $packages = InsurancePackage::where('is_active', true)->orderBy('id')->get();
        $packagesInfo = $packages->map(function ($pkg) {
            return "Package {$pkg->id}: {$pkg->name} | Price: ৳{$pkg->price} | Coverage: ৳{$pkg->coverage_amount} | {$pkg->duration_months} months";
        })->implode("\n");

        $lastImageInfo = session('chatbot_last_image_info');
        $allContext = $userContext
            . "\n\nAVAILABLE PACKAGES:\n" . $packagesInfo
            . ($lastImageInfo ? "\n\nPREVIOUS EXTRACTED IMAGE DETAILS:\n" . $lastImageInfo : "");

        $promptMessage = $message !== ''
            ? $message
            : 'Analyze this image and extract any insurance package order or claim details (package name/id, policy number, bill amount, reason).';

        // AI-FIRST: Send to AI model first for reasoning + native Function/Tool Calling
        $toolResult = $this->runAiWithTools($promptMessage, $allContext, $user->id, $imageDataUrl);
        if ($toolResult['used_tool']) {
            if ($imageDataUrl && !empty($this->lastOcrText)) {
                session(['chatbot_last_image_info' => $this->lastOcrText]);
            }
            return response()->json(['reply' => $toolResult['reply']]);
        }

        // Safety-net fallback to deterministic handlers (preserved, not deleted) if AI returned text without calling a tool
        if (!$imageDataUrl) {

        // Handle pending multi-turn selection (when bot just asked which package or order)
        $pending = session('chatbot_pending');
        if ($pending === 'order') {
            if (preg_match('/^(\d+)$/', $message, $numMatch)) {
                session()->forget('chatbot_pending');
                return response()->json(['reply' => $this->createOrder($user->id, (int)$numMatch[1])]);
            }
            $matchedPkg = InsurancePackage::where('is_active', true)->get()
                ->first(fn($pkg) => stripos($message, $pkg->name) !== false);
            if ($matchedPkg) {
                session()->forget('chatbot_pending');
                return response()->json(['reply' => $this->createOrder($user->id, $matchedPkg->id)]);
            }
        } elseif ($pending === 'claim') {
            if (preg_match('/\b(PL-\d{4}-[A-Z0-9]+)\b/i', $message, $policyMatch)) {
                $orderId = Order::where('user_id', $user->id)
                    ->where('policy_number', strtoupper($policyMatch[1]))
                    ->value('id');
                if ($orderId) {
                    session()->forget('chatbot_pending');
                    return response()->json(['reply' => $this->createClaim($user->id, $orderId, 0, 'Claim requested via chat')]);
                }
            }
        }

        // Check if user just sent a number (likely responding to order/claim question)
        if (preg_match('/^(\d+)$/', $message, $numMatch)) {
            $num = (int)$numMatch[1];

            $recentOrders = Order::where('user_id', $user->id)
                ->where('status', 'active')
                ->orderBy('created_at', 'desc')
                ->limit(5)
                ->get();

            $matchedOrder = $recentOrders->where('id', $num)->first();
            if ($matchedOrder) {
                session()->forget('chatbot_pending');
                $claimResult = $this->createClaim($user->id, $num, 0, 'Claim requested via chat');
                return response()->json(['reply' => $claimResult]);
            }
        }

        // FIRST: Dynamic claim creation (English / Bengali / Banglish, Order ID or Policy Number)
        if ($claimReply = $this->resolveClaimIntent($message, $user->id)) {
            return response()->json(['reply' => $claimReply]);
        }

        // SECOND: Dynamic order/package purchase (Package ID, Package Name, or package list)
        if ($orderReply = $this->resolveOrderIntent($message, $user->id)) {
            return response()->json(['reply' => $orderReply]);
        }

        // THIRD: Policy-wise full details (per-policy breakdown)
        if ($policyDetailsReply = $this->resolvePolicyDetailsIntent($message, $user->id)) {
            return response()->json(['reply' => $policyDetailsReply]);
        }

        // FOURTH: Exact claim & remaining coverage summary (avoids LLM math mistakes)
        if ($claimSummaryReply = $this->resolveClaimSummaryIntent($message, $user->id)) {
            return response()->json(['reply' => $claimSummaryReply]);
        }

        // FIFTH: Available packages / premium inquiry
        if ($packageListReply = $this->resolvePackageListIntent($message)) {
            return response()->json(['reply' => $packageListReply]);
        }
        } // end text-only safety-net paths

        $reply = $toolResult['reply'] ?? $this->callMiniMax($promptMessage, $allContext, $imageDataUrl);
        if ($actionReply = $this->executeAiAction($reply, $user->id)) {
            session()->forget(['chatbot_pending', 'chatbot_last_image_info']);
            return response()->json(['reply' => $actionReply]);
        }

        if ($imageDataUrl && !empty($this->lastOcrText)) {
            session(['chatbot_last_image_info' => $this->lastOcrText]);
        } elseif ($imageDataUrl) {
            session(['chatbot_last_image_info' => $reply]);
        }

        return response()->json(['reply' => $reply]);
    }

    /**
     * AI-First Function Calling pipeline:
     * 1) Sends user message/image to AI (Gemini primary for fast tool calling -> Z.ai glm-5.3 -> Local Ollama)
     * 2) Executes any requested PHP function tools (create_order, create_claim, get_policies, get_claim_summary, get_packages)
     * 3) Passes tool result back to AI to formulate the final customer reply (preserving exact figures).
     */
    private function runAiWithTools(string $message, string $allContext, int $userId, ?string $imageDataUrl = null): array
    {
        $apiKey = config('services.minimax.api_key');
        $host = rtrim((string)config('services.minimax.host', 'https://generativelanguage.googleapis.com/v1beta/openai'), '/');
        $model = config('services.minimax.model', 'gemini-3.1-flash-lite');

        $systemPrompt = "You are Unisoft AI Insurance Assistant. Analyze the user's request carefully. "
            . "Use the provided functions/tools whenever the user asks to buy/order a package or policy, file a claim, view policies/orders, check claim/coverage totals, or list available packages. "
            . "If an image is attached, extract all text/fields (Name, Phone, Email, Policy Number, Amount, Reason) and call the appropriate tool if requested. "
            . "When presenting a tool result to the user, keep ALL numbers, IDs, policy numbers, customer details, and amounts 100% exact in standard digits (0-9, e.g., ৳1,002,000.00). "
            . "Respond concisely in the user's language (English, Bengali, or Banglish).\n\n" . $allContext;

        $userContent = $imageDataUrl
            ? [
                ['type' => 'text', 'text' => $message],
                ['type' => 'image_url', 'image_url' => ['url' => $imageDataUrl]],
            ]
            : $message;

        $tools = $this->getToolDefinitions();

        if (!empty($apiKey)) {
            try {
                $messages = [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userContent],
                ];

                $res = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ])->timeout(25)->post($host . '/v1/chat/completions', [
                    'model' => $model,
                    'messages' => $messages,
                    'tools' => $tools,
                    'temperature' => 0.1,
                    'max_tokens' => 700,
                ]);

                if ($res->status() === 200) {
                    $assistantMsg = $res->json()['choices'][0]['message'] ?? null;
                    if ($assistantMsg && !empty($assistantMsg['tool_calls'])) {
                        $messages[] = $assistantMsg;
                        $rawToolOutputs = [];
                        $directReturn = false;

                        foreach ($assistantMsg['tool_calls'] as $tc) {
                            $fnName = $tc['function']['name'] ?? '';
                            if (in_array($fnName, ['get_policies', 'get_claim_summary'], true)) {
                                $directReturn = true;
                            }
                            $args = json_decode((string)($tc['function']['arguments'] ?? '{}'), true) ?: [];
                            $toolOutput = $this->dispatchToolCall($fnName, $args, $userId);
                            $rawToolOutputs[] = $toolOutput;

                            $messages[] = [
                                'role' => 'tool',
                                'tool_call_id' => $tc['id'] ?? $fnName,
                                'content' => $toolOutput,
                            ];
                        }

                        // Return exact structured PHP output for multi-item reports so the LLM never summarizes them as "listed above"
                        if ($directReturn) {
                            return ['used_tool' => true, 'reply' => implode("\n\n", $rawToolOutputs)];
                        }

                        // Second AI pass: AI reads the real PHP function result and replies to the customer
                        $res2 = Http::withHeaders([
                            'Authorization' => 'Bearer ' . $apiKey,
                            'Content-Type' => 'application/json',
                        ])->timeout(20)->post($host . '/v1/chat/completions', [
                            'model' => $model,
                            'messages' => $messages,
                            'temperature' => 0.1,
                            'max_tokens' => 800,
                        ]);

                        if ($res2->status() === 200) {
                            $finalText = trim((string)($res2->json()['choices'][0]['message']['content'] ?? ''));
                            if ($finalText !== '') {
                                return ['used_tool' => true, 'reply' => $this->cleanResponse($finalText)];
                            }
                        }

                        return ['used_tool' => true, 'reply' => implode("\n\n", $rawToolOutputs)];
                    }

                    if (!empty($assistantMsg['content'])) {
                        return ['used_tool' => false, 'reply' => $this->cleanResponse($assistantMsg['content'])];
                    }
                }
            } catch (\Exception $e) {
                // Fall through to Z.ai / Local Ollama
            }
        }

        // Cloud / Local fallback if primary Gemini failed
        return ['used_tool' => false, 'reply' => null];
    }

    private function getToolDefinitions(): array
    {
        return [
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_packages',
                    'description' => 'Get all active insurance packages with ID, name, price, coverage amount, and duration.',
                    'parameters' => ['type' => 'object', 'properties' => new \stdClass()],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'create_order',
                    'description' => 'Purchase/order an insurance package for the user. Extract customer_name, customer_phone, customer_email from the message or previous image details if present.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'package_id' => ['type' => 'integer', 'description' => 'Active InsurancePackage ID (default to the only active package if only one exists)'],
                            'customer_name' => ['type' => 'string', 'description' => 'Customer full name if provided'],
                            'customer_phone' => ['type' => 'string', 'description' => 'Customer phone number if provided'],
                            'customer_email' => ['type' => 'string', 'description' => 'Customer email if provided'],
                        ],
                        'required' => ['package_id'],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_policies',
                    'description' => 'Get policy-wise details (Order ID, Policy Number, Customer Name/Email, Package, Price, Coverage, Claimed, Remaining, Valid Dates, Claims count).',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'order_id' => ['type' => 'integer', 'description' => 'Optional specific numeric Order ID'],
                            'policy_number' => ['type' => 'string', 'description' => 'Optional specific Policy Number like PL-2026-...'],
                            'latest_only' => ['type' => 'boolean', 'description' => 'Set true if user asks which policy they just bought'],
                        ],
                    ],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'get_claim_summary',
                    'description' => 'Get exact total claim count, total claimed amount, total remaining claimable coverage, and per-policy balance.',
                    'parameters' => ['type' => 'object', 'properties' => new \stdClass()],
                ],
            ],
            [
                'type' => 'function',
                'function' => [
                    'name' => 'create_claim',
                    'description' => 'File a new insurance claim against an active policy/order.',
                    'parameters' => [
                        'type' => 'object',
                        'properties' => [
                            'order_id' => ['type' => 'integer', 'description' => 'Numeric Order ID (e.g. 25)'],
                            'policy_number' => ['type' => 'string', 'description' => 'Policy Number (e.g. PL-2026-...) if order_id is not given'],
                            'amount' => ['type' => 'number', 'description' => 'Claim amount in BDT (e.g. 2000 for 2k); 0 if not specified'],
                            'reason' => ['type' => 'string', 'description' => 'Short reason for the claim'],
                        ],
                    ],
                ],
            ],
        ];
    }

    private function dispatchToolCall(string $name, array $args, int $userId): string
    {
        switch ($name) {
            case 'get_packages':
                return $this->resolvePackageListIntent('ki ki package ace?') ?? 'No active packages found.';

            case 'create_order':
                $packageId = (int)($args['package_id'] ?? 0);
                if ($packageId <= 0) {
                    $packageId = (int)(InsurancePackage::where('is_active', true)->value('id') ?? 0);
                }
                $customerInfo = array_merge($this->extractCustomerInfoFromSession(), array_filter([
                    'name' => $args['customer_name'] ?? null,
                    'phone' => $args['customer_phone'] ?? null,
                    'email' => $args['customer_email'] ?? null,
                ]));
                session()->forget(['chatbot_pending', 'chatbot_last_image_info']);
                return $this->createOrder($userId, $packageId, $customerInfo);

            case 'get_policies':
                if (!empty($args['latest_only'])) {
                    return $this->resolvePolicyDetailsIntent('ami ekhon konta kinla', $userId) ?? 'No policies found.';
                }
                if (!empty($args['policy_number'])) {
                    return $this->resolvePolicyDetailsIntent('policy details ' . $args['policy_number'], $userId) ?? 'Policy not found.';
                }
                if (!empty($args['order_id'])) {
                    return $this->resolvePolicyDetailsIntent('Order #' . (int)$args['order_id'] . ' details', $userId) ?? 'Order not found.';
                }
                return $this->resolvePolicyDetailsIntent('sob golo policy details', $userId) ?? 'No policies found.';

            case 'get_claim_summary':
                return $this->resolveClaimSummaryIntent('total claim and coverage balance?', $userId) ?? 'No claims found.';

            case 'create_claim':
                $orderId = !empty($args['order_id']) ? (int)$args['order_id'] : null;
                if (!$orderId && !empty($args['policy_number'])) {
                    $orderId = Order::where('user_id', $userId)
                        ->where('policy_number', strtoupper(trim((string)$args['policy_number'])))
                        ->value('id');
                }
                if (!$orderId) {
                    return 'Please specify a valid Order ID or Policy Number to file a claim.';
                }
                $amount = (float)($args['amount'] ?? 0);
                $reason = trim((string)($args['reason'] ?? '')) ?: 'Claim requested via chat';
                return $this->createClaim($userId, $orderId, $amount, $reason);

            default:
                return 'Unknown tool.';
        }
    }

    private function normalizeDigits(string $text): string
    {
        return strtr($text, ['০'=>'0','১'=>'1','২'=>'2','৩'=>'3','৪'=>'4','৫'=>'5','৬'=>'6','৭'=>'7','৮'=>'8','৯'=>'9']);
    }

    /**
     * Extract Name, Phone, Email from previous OCR image text stored in session.
     */
    private function extractCustomerInfoFromSession(): array
    {
        $info = [];
        $raw = (string)session('chatbot_last_image_info', '');
        if ($raw === '') {
            return $info;
        }
        $norm = $this->normalizeDigits($raw);
        if (preg_match('/(?:name|নাম)\s*[:：]\s*([^\r\n,]+)/iu', $norm, $m)) {
            $info['name'] = trim($m[1]);
        }
        if (preg_match('/(?:phone|mobile|ফোন|মোবাইল)\s*(?:number|no)?\s*[:：]\s*([0-9+\-\s]{7,20})/iu', $norm, $m)) {
            $info['phone'] = trim($m[1]);
        } elseif (preg_match('/\b(01[3-9]\d{2}[-\s]?\d{6})\b/', $norm, $m)) {
            $info['phone'] = trim($m[1]);
        }
        if (preg_match('/[A-Z0-9._%+-]+@[A-Z0-9.-]+\.[A-Z]{2,}/i', $norm, $m)) {
            $info['email'] = trim($m[0]);
        }
        return $info;
    }

    /**
     * Return exact active insurance packages & premium details from MySQL.
     */
    private function resolvePackageListIntent(string $message): ?string
    {
        $hasPkgOrPrem = preg_match('/\b(package|packages|pakeg|plan|plans|premium)\b|প্যাকেজ|প্রিমিয়াম/iu', $message);
        $isAskingList = preg_match('/\b(calculate|list|available|ki\s*ki|koto|price|cost|detail|details|show|dekhaw|dekhao)\b|কি\s*কি|কত|দাম|দেখাও/iu', $message);
        $isBuying = preg_match('/\b(buy|purchase|order|ordar|kino|kinbo|kinte|nite|nibo|chalu)\b|কিন|নিতে|অর্ডার/iu', $message);

        if (!$hasPkgOrPrem || !$isAskingList || $isBuying) {
            return null;
        }

        $packages = InsurancePackage::where('is_active', true)->orderBy('id')->get();
        if ($packages->isEmpty()) {
            return 'বর্তমানে কোনো সক্রিয় প্যাকেজ নেই।';
        }

        $lines = $packages->map(function ($pkg) {
            return "Package #{$pkg->id}: {$pkg->name}\n"
                . "Price: ৳" . number_format((float)$pkg->price, 2)
                . " | Coverage: ৳" . number_format((float)$pkg->coverage_amount, 2)
                . " | Duration: {$pkg->duration_months} months";
        })->implode("\n-----------------------------\n");

        return "আমাদের সক্রিয় প্যাকেজসমূহ:\n\n{$lines}\n\nকিনতে চাইলে লিখুন: \"Package 2\" বা \"Standard Cover Plan nite cai\"";
    }

    /**
     * Return full policy-wise details (Price, Coverage, Claimed, Remaining, Validity, Claims)
     * for all user policies or a specific Order ID / Policy Number.
     */
    private function resolvePolicyDetailsIntent(string $message, int $userId): ?string
    {
        $isLatestQuestion = preg_match('/\b(ekhon|last|latest|recent|just|kinlam|kinla)\b|এখন|সর্বশেষ/iu', $message)
            && preg_match('/\b(konta|koyta|policy|polisy|order|package|pakeg|kinlam|kinla)\b|কোনটা|পলিসি|অর্ডার/iu', $message);
        $hasPolicyWord = preg_match('/\b(policy|polisy|policies|order|orders|ordar)\b|পলিসি|অর্ডার/iu', $message)
            || (preg_match('/\b(package|packages|pakeg|pkg)\b|প্যাকেজ/iu', $message)
                && preg_match('/\b(kina|ace|ache|amar|amr|my|have|active)\b|কেনা|আছে|আমার/iu', $message));
        $hasDetailWord = preg_match('/\b(detail|details|wise|ways|status|list|all|sob|gob|show|dekhaw|dekhao|dekhte|din|customer|owner)\b|দেখাও|দিন|তালিকা|বিস্তারিত|সবগুলো|গ্রাহক/iu', $message);
        $isCountQuestion = preg_match('/\b(mot|koyta|koita|koto\s*golo|koto\s*gula|kotogulo|how many|total|count)\b|মোট|কয়টা|কতটি|কতগুলো/iu', $message);
        $isAllFollowup = preg_match('/^(sob\s*golo|sob\s*gula|sob|gob|all|সবগুলো|সব)$/iu', trim($message));

        if (!$isAllFollowup && !$isLatestQuestion && (!$hasPolicyWord || (!$hasDetailWord && !$isCountQuestion))) {
            return null;
        }

        $query = Order::where('user_id', $userId)->with(['package', 'user'])->orderBy('id', 'desc');

        if ($isLatestQuestion && !$hasDetailWord && !$isCountQuestion) {
            $query->limit(1);
        } elseif (preg_match('/\b(PL-\d{4}-[A-Z0-9]+)\b/i', $message, $pm)) {
            $query->where('policy_number', strtoupper($pm[1]));
        } elseif (preg_match('/(?:order|ordar|policy|polisy)\s*(?:no|number)?\s*[#:]?\s*(\d+)|#(\d+)/i', $message, $om)) {
            $query->where('id', (int)($om[1] ?: $om[2]));
        }

        $orders = $query->get();
        if ($orders->isEmpty()) {
            return 'আপনার কোনো পলিসি পাওয়া যায়নি।';
        }

        $orderIds = $orders->pluck('id');
        $claimsByOrder = Claim::whereIn('order_id', $orderIds)
            ->get()
            ->groupBy('order_id');

        $blocks = $orders->map(function ($order) use ($claimsByOrder) {
            $orderClaims = $claimsByOrder->get($order->id, collect());
            $claimed = (float)$orderClaims->where('status', '!=', 'rejected')->sum('claim_amount');
            $coverage = (float)$order->package->coverage_amount;
            $remaining = max(0, $coverage - $claimed);
            $validFrom = $order->start_date ? \Carbon\Carbon::parse($order->start_date)->format('d M Y') : 'N/A';
            $validTo = $order->end_date ? \Carbon\Carbon::parse($order->end_date)->format('d M Y') : 'N/A';

            $customerName = $order->user?->name ?? 'N/A';
            $customerEmail = $order->user?->email ?? 'N/A';

            return "Order #{$order->id} | Policy: {$order->policy_number}\n"
                . "Customer: {$customerName} | Email: {$customerEmail}\n"
                . "Package: {$order->package->name} | Status: " . ucfirst($order->status) . "\n"
                . "Price: ৳" . number_format((float)$order->package->price, 2) . " | Coverage: ৳" . number_format($coverage, 2) . "\n"
                . "Claimed: ৳" . number_format($claimed, 2) . " | Remaining: ৳" . number_format($remaining, 2) . "\n"
                . "Valid: {$validFrom} - {$validTo} | Claims: " . $orderClaims->count();
        });

        return "আপনার পলিসিগুলোর বিস্তারিত তথ্য (মোট {$orders->count()}টি):\n\n"
            . $blocks->implode("\n-----------------------------\n");
    }

    /**
     * Return exact PHP-calculated claim totals and remaining claimable coverage per policy,
     * preventing LLM arithmetic errors.
     */
    private function resolveClaimSummaryIntent(string $message, int $userId): ?string
    {
        $hasClaimOrCoverageWord = preg_match('/\b(claim|cliam|claims|cliams|coverage|balance)\b|ক্লেইম|দাবি|কভারেজ|ব্যালেন্স/iu', $message);
        $isSummaryQuestion = preg_match('/\b(koto|koty|kototakar|koyta|koita|koto\s*golo|koto\s*gula|how much|how many|total|remaining|balance|parbo|ace|ache|koreci|koresi|korchi|status|list)\b|কত|কয়টা|আছে|পারবো|বাকি/iu', $message);

        if (!$hasClaimOrCoverageWord || !$isSummaryQuestion) {
            return null;
        }

        $orders = Order::where('user_id', $userId)->with('package')->orderBy('id', 'desc')->get();
        $claims = Claim::where('user_id', $userId)->with('order')->orderBy('id', 'desc')->get();

        $claimsByOrder = $claims->groupBy('order_id');
        $totalClaimed = (float)$claims->where('status', '!=', 'rejected')->sum('claim_amount');
        $totalRemaining = 0.0;
        $remainingLines = [];

        foreach ($orders as $order) {
            if ($order->status !== 'active') {
                continue;
            }
            $orderClaimed = (float)$claimsByOrder->get($order->id, collect())->where('status', '!=', 'rejected')->sum('claim_amount');
            $coverage = (float)$order->package->coverage_amount;
            $rem = max(0.0, $coverage - $orderClaimed);
            $totalRemaining += $rem;
            $remainingLines[] = "Order #{$order->id} ({$order->policy_number}): Claimed ৳" . number_format($orderClaimed, 2) . " | Remaining ৳" . number_format($rem, 2);
        }

        $claimLines = $claims->map(function ($c) {
            $pol = $c->order?->policy_number ?? 'N/A';
            return "• Claim #{$c->claim_number} (Order #{$c->order_id} / {$pol}): ৳" . number_format((float)$c->claim_amount, 2) . " [" . ucfirst($c->status) . "]";
        })->implode("\n");

        return "আপনার ক্লেইম ও কভারেজের সঠিক হিসাব:\n\n"
            . "• মোট ক্লেইম সংখ্যা: {$claims->count()}টি\n"
            . "• মোট ক্লেইম করা হয়েছে: ৳" . number_format($totalClaimed, 2) . "\n"
            . "• বাকি সব অ্যাক্টিভ পলিসি মিলিয়ে আরও ক্লেইম করতে পারবেন: ৳" . number_format($totalRemaining, 2) . "\n\n"
            . ($claimLines ? "আপনার ক্লেইমগুলো:\n{$claimLines}\n\n" : "")
            . ($remainingLines ? "পলিসি অনুযায়ী ব্যালেন্স:\n" . implode("\n", $remainingLines) : "");
    }

    /**
     * Match claim creation intent across English, Bengali, and Banglish phrasing,
     * resolving either an Order ID (#5) or Policy Number (PL-2026-...).
     */
    private function resolveClaimIntent(string $message, int $userId): ?string
    {
        $hasClaimWord = preg_match('/\b(claim|cliam|claims|cliams)\b|ক্লেইম|দাবি/iu', $message);
        $hasActionWord = preg_match('/\b(file|create|submit|make|apply|request|add|new|open|koro|kore|korbo|korte|koren|korun|chai|cai|dao|daw|deo|dibo)\b|করো|করতে|চাই|দাও|জমা/iu', $message);

        if (!$hasClaimWord || !$hasActionWord) {
            return null;
        }

        $orderId = null;
        if (preg_match('/\b(PL-\d{4}-[A-Z0-9]+)\b/i', $message, $policyMatch)) {
            $orderId = Order::where('user_id', $userId)
                ->where('policy_number', strtoupper($policyMatch[1]))
                ->value('id');

            if (!$orderId) {
                return 'Policy not found. Please provide a valid policy number or order ID.';
            }
        } elseif (preg_match('/(?:order|ordar|policy|polisy)\s*(?:no|number)?\s*[#:]?\s*(\d+)|#(\d+)/i', $message, $orderMatch)) {
            $orderId = (int)($orderMatch[1] ?: $orderMatch[2]);
        }

        if ($orderId) {
            $amount = $this->extractClaimAmount($message);

            $reason = 'Claim requested via chat';
            if (preg_match('/(?:for|because|due to|reason|কারণ|জন্য)\s+(.+)/iu', $message, $reasonMatch)) {
                $reason = trim($reasonMatch[1]);
            }

            session()->forget('chatbot_pending');
            return $this->createClaim($userId, $orderId, $amount, $reason);
        }

        // Ignore capability/status questions ("ami claim korte parbo ekhon ?") when no ID is provided
        if (preg_match('/\b(parbo|pari|can\s+i|how|status|hoyce|hoise|ache)\b|পারবো|পারি|কীভাবে|\?$/iu', $message)) {
            return null;
        }

        $orders = Order::where('user_id', $userId)
            ->where('status', 'active')
            ->with('package')
            ->orderBy('created_at', 'desc')
            ->limit(5)
            ->get();

        if ($orders->count() > 0) {
            session(['chatbot_pending' => 'claim']);
            $ordersList = $orders->map(function ($order) {
                return "Order #{$order->id}: {$order->package->name} (Policy: {$order->policy_number})";
            })->implode("\n");

            return "কোন অর্ডারের জন্য ক্লেইম করতে চান? অর্ডার নম্বর বা পলিসি নম্বর বলুন:\n\n" . $ordersList . "\n\nউদাহরণ: \"Order #5\", \"PL-...\" বা শুধু \"5\"";
        }

        return 'আপনার কোনো সক্রিয় পলিসি নেই। প্রথমে একটি প্যাকেজ কিনুন।';
    }

    /**
     * Match package purchase/order intent across English, Bengali, and Banglish phrasing,
     * resolving either a Package ID or an active InsurancePackage name.
     */
    private function resolveOrderIntent(string $message, int $userId): ?string
    {
        // Skip status/detail/verification questions ("amr order kora hoyce ?", "Order #25 er details dekhaw")
        if (preg_match('/\b(hoyce|hoise|status|ache|ace|complete|parbo|detail|details|wise|ways|dekhaw|dekhao|dekhte|show|list)\b|হয়েছে|আছে|কিনা|বিস্তারিত|দেখাও|\?$/iu', $message)) {
            return null;
        }

        $customerInfo = $this->extractCustomerInfoFromSession();

        if (preg_match('/(?:package|pakeg|pkg|pack|plan|policy|polisy|প্যাকেজ|পলিসি)\s*(?:number|no|#|:)?\s*(\d+)/iu', $message, $matches)
            || preg_match('/(?:buy|purchase|order|ordar|get|take|kino|kinun|nite|nibo|kinbo|kinte|chalu|কিনতে|নিতে|অর্ডার)\s+(?:a\s+|the\s+)?(?:package|pakeg|pkg|pack|plan|policy|polisy|প্যাকেজ|পলিসি)?\s*(?:#|no|number)?\s*(\d+)/iu', $message, $matches)) {
            session()->forget(['chatbot_pending', 'chatbot_last_image_info']);
            return $this->createOrder($userId, (int)$matches[1], $customerInfo);
        }

        $hasBuyIntent = preg_match('/\b(?:want|need|like)\s+(?:to\s+)?(?:buy|purchase|get|order|ordar|take)\b/i', $message)
            || preg_match('/(?:buy|purchase|order|ordar|get|take|package|pakeg|plan|policy|polisy|প্যাকেজ|পলিসি).*(?:kino|kinun|nite|nibo|kinbo|kinte|chai|cai|chay|koro|kore|korbo|chalu|daw|dao|নিতে|কিনতে|কিনো|চাই|করো)/iu', $message)
            || preg_match('/(?:kino|kinun|nite|nibo|kinbo|kinte|নিতে|কিনতে|কিনো)\s*(?:chai|cai|chay|চাই)?/iu', $message);

        if (!$hasBuyIntent) {
            return null;
        }

        $packages = InsurancePackage::where('is_active', true)->orderBy('id')->get();

        foreach ($packages as $pkg) {
            if (stripos($message, $pkg->name) !== false) {
                session()->forget(['chatbot_pending', 'chatbot_last_image_info']);
                return $this->createOrder($userId, $pkg->id, $customerInfo);
            }
        }

        // If only 1 active package exists and user gave a direct order/buy intent (e.g. "ami eta kinte cai", "eta diye arekti policy kino"), create it directly
        if ($packages->count() === 1 && preg_match('/\b(kino|kinun|kinte|kinbo|nite|nibo|koro|kore|daw|dao|chalu|buy|order|purchase|eta|this)\b|কিনো|কিনতে|নিতে|করো|দাও/iu', $message)) {
            session()->forget(['chatbot_pending', 'chatbot_last_image_info']);
            return $this->createOrder($userId, $packages->first()->id, $customerInfo);
        }

        session(['chatbot_pending' => 'order']);
        $packagesList = $packages->map(function ($pkg) {
            return "Package {$pkg->id}: {$pkg->name} | Price: ৳{$pkg->price} | Coverage: ৳{$pkg->coverage_amount} | {$pkg->duration_months} months";
        })->implode("\n");

        return "Great! Here are our packages:\n\n" . $packagesList . "\n\nWhich package would you like? Just say the number (like \"1\" or \"Package 1\") or the package name.";
    }

    /**
     * Execute a structured action emitted by the LLM when natural phrasing bypassed regexes.
     */
    private function executeAiAction(string $reply, int $userId): ?string
    {
        if (preg_match('/\[\[ACTION:CREATE_ORDER\|package_id=(\d+)([^\]]*)(?:\]\])?/i', $reply, $m)) {
            $extra = $m[2] ?? '';
            $customerInfo = [];
            if (preg_match('/\|name=([^|\]]*)/i', $extra, $nm)) {
                $customerInfo['name'] = trim($nm[1]);
            }
            if (preg_match('/\|phone=([^|\]]*)/i', $extra, $ph)) {
                $customerInfo['phone'] = trim($ph[1]);
            }
            if (preg_match('/\|email=([^|\]]*)/i', $extra, $em)) {
                $customerInfo['email'] = trim($em[1]);
            }
            return $this->createOrder($userId, (int)$m[1], $customerInfo);
        }

        if (preg_match('/\[\[ACTION:CREATE_CLAIM\|order_id=(\d+)\|amount=([\d.]+)\|reason=([^\]]*)(?:\]\])?/i', $reply, $m)) {
            $reason = trim($m[3]) ?: 'Claim requested via chat';
            return $this->createClaim($userId, (int)$m[1], (float)$m[2], $reason);
        }

        return null;
    }

    private function createOrder($userId, $packageId, array $customerInfo = [])
    {
        DB::beginTransaction();
        try {
            $package = InsurancePackage::find($packageId);
            if (!$package) {
                return 'Package not found. Please select a valid package number (1, 2, or 3).';
            }

            $user = \App\Models\User::find($userId);
            $customerName = !empty($customerInfo['name']) ? $customerInfo['name'] : ($user?->name ?? 'N/A');
            $customerEmail = !empty($customerInfo['email']) ? $customerInfo['email'] : ($user?->email ?? 'N/A');
            $customerPhone = !empty($customerInfo['phone']) ? $customerInfo['phone'] : null;

            $policyNumber = 'PL-' . date('Y') . '-' . strtoupper(uniqid());
            $startDate = now();
            $endDate = now()->addMonths($package->duration_months);

            $order = Order::create([
                'user_id' => $userId,
                'insurance_package_id' => $packageId,
                'policy_number' => $policyNumber,
                'status' => 'active',
                'start_date' => $startDate,
                'end_date' => $endDate,
            ]);

            DB::commit();

            $customerLines = "Customer Name: {$customerName}\nEmail: {$customerEmail}";
            if ($customerPhone) {
                $customerLines .= "\nPhone: {$customerPhone}";
            }

            return "Policy Created Successfully!

{$customerLines}
Policy Number: {$policyNumber}
Package: {$package->name}
Coverage: ৳{$package->coverage_amount}
Price: ৳{$package->price}
Valid: {$startDate->format('d M Y')} - {$endDate->format('d M Y')}
Status: Active

Congratulations! Your policy is now active.";

        } catch (\Exception $e) {
            DB::rollBack();
            return 'Error: ' . $e->getMessage();
        }
    }

    /**
     * Extract claim amount from text, supporting '2k'/'2.5k', currency suffixes, and bare numbers near claim words,
     * while ignoring order/policy IDs.
     */
    private function extractClaimAmount(string $message): float
    {
        $clean = preg_replace('/\bPL-\d{4}-[A-Z0-9]+\b/i', '', $message);
        $clean = preg_replace('/(?:order|ordar|policy|polisy)\s*(?:no|number)?\s*[#:]?\s*\d+|#\d+/i', '', $clean);

        if (preg_match('/(\d+(?:\.\d+)?)\s*k\b/i', $clean, $m)) {
            return (float)$m[1] * 1000;
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:tk|৳|taka|bdt|টাকা)/iu', $clean, $m)
            || preg_match('/৳\s*(\d+(?:\.\d+)?)/u', $clean, $m)) {
            return (float)$m[1];
        }
        if (preg_match('/(\d+(?:\.\d+)?)\s*(?:er\s+)?(?:claim|cliam|ক্লেইম|দাবি)/iu', $clean, $m)
            || preg_match('/(?:claim|cliam|ক্লেইম|দাবি)\s*(?:for|of|amount)?\s*(\d+(?:\.\d+)?)/iu', $clean, $m)) {
            return (float)$m[1];
        }

        return 0.0;
    }

    private function createClaim($userId, $orderId, $amount, $reason)
    {
        DB::beginTransaction();
        try {
            $order = Order::where('id', $orderId)
                ->where('user_id', $userId)
                ->with('package')
                ->first();
            
            if (!$order) {
                return 'Order not found. Please provide a valid order number.';
            }

            if ($order->status !== 'active') {
                return 'This policy is not active. You can only file claims for active policies.';
            }

            $coverage = (float)$order->package->coverage_amount;
            $alreadyClaimed = (float)Claim::where('order_id', $order->id)
                ->where('status', '!=', 'rejected')
                ->sum('claim_amount');
            $remaining = max(0, $coverage - $alreadyClaimed);

            if ($remaining <= 0) {
                return "Coverage limit reached. You have already claimed the full ৳{$coverage} for this policy.";
            }

            if ($amount <= 0) {
                $amount = $remaining;
            } elseif ($amount > $remaining) {
                return "Claim amount (৳{$amount}) exceeds your remaining coverage (৳{$remaining}).";
            }

            $claimNumber = 'CLM-' . date('Y') . '-' . strtoupper(uniqid());

            $claim = Claim::create([
                'user_id' => $userId,
                'insurance_package_id' => $order->insurance_package_id,
                'order_id' => $order->id,
                'claim_number' => $claimNumber,
                'claim_amount' => $amount,
                'reason' => $reason,
                'status' => 'submitted',
            ]);

            DB::commit();

            return "Claim Filed Successfully!

Claim Number: {$claimNumber}
Policy: {$order->package->name}
Policy Number: {$order->policy_number}
Claim Amount: ৳{$amount}
Reason: {$reason}
Status: Submitted

Your claim has been submitted for review. We will contact you within 2-3 business days.";

        } catch (\Exception $e) {
            DB::rollBack();
            return 'Error: ' . $e->getMessage();
        }
    }

    private function callMiniMax($message, $userContext, ?string $imageDataUrl = null)
    {
        $apiKey = config('services.minimax.api_key');
        $host = config('services.minimax.host', 'https://api.minimax.io');
        $model = config('services.minimax.model', 'MiniMax-M2.1');

        $userContent = $imageDataUrl
            ? [
                ['type' => 'text', 'text' => $message],
                ['type' => 'image_url', 'image_url' => ['url' => $imageDataUrl]],
            ]
            : $message;

        $imageInstruction = $imageDataUrl
            ? " An image is attached: extract package/policy/bill/receipt/prescription details from the image. If it clearly shows a medical bill/receipt/claim document and the user has an active policy in YOUR POLICIES (use the matching policy, or the only active policy if just one exists), output ONLY [[ACTION:CREATE_CLAIM|order_id=<id>|amount=<extracted_total_or_0>|reason=<short_summary>]]. If it clearly shows a package to buy from AVAILABLE PACKAGES, output ONLY [[ACTION:CREATE_ORDER|package_id=<id>]]. Otherwise summarize the extracted details and ask how to proceed."
            : "";

        $systemPrompt = "You are Unisoft AI Insurance Assistant. Be friendly and helpful. Give SHORT, DIRECT answers. Never show internal thinking or notes. Never explain what you are doing. Just give the answer. Speak naturally like a human. If the user is clearly requesting to BUY/ORDER a specific package from AVAILABLE PACKAGES (and NOT asking a question), reply ONLY with: [[ACTION:CREATE_ORDER|package_id=<id>|name=<customer_name_if_known>|phone=<phone_if_known>|email=<email_if_known>]]. If the user is clearly requesting to FILE/SUBMIT a claim for a specific active order from YOUR POLICIES (and NOT asking a question), reply ONLY with: [[ACTION:CREATE_CLAIM|order_id=<id>|amount=<number_or_0>|reason=<short_reason>]]." . $imageInstruction . " " . $userContext;

        // Tier 1 (Primary): Local Ollama (glm-ocr for images + qwen3.5:4b for chat/reasoning)
        if ($ollamaReply = $this->callOllamaFallback($message, $systemPrompt, $imageDataUrl)) {
            return $ollamaReply;
        }

        // Tier 2 (Fallback 1): Google Gemini
        if (!empty($apiKey)) {
            try {
                $response = Http::withHeaders([
                    'Authorization' => 'Bearer ' . $apiKey,
                    'Content-Type' => 'application/json',
                ])->timeout(30)->post($host . '/v1/chat/completions', [
                    'model' => $model,
                    'messages' => [
                        ['role' => 'system', 'content' => $systemPrompt],
                        ['role' => 'user', 'content' => $userContent],
                    ],
                    'temperature' => 0.3,
                    'max_tokens' => 500,
                ]);

                if ($response->status() === 200) {
                    $data = $response->json();
                    if (!empty($data['choices'][0]['message']['content'])) {
                        return $this->cleanResponse($data['choices'][0]['message']['content']);
                    }
                }
            } catch (\Exception $e) {
                // Fall through to Tier 3
            }
        }

        // Tier 3 (Fallback 2): Z.ai glm-5.3 (text-only)
        if (!$imageDataUrl && ($anthropicReply = $this->callAnthropicFallback($message, $systemPrompt)) !== null) {
            return $anthropicReply;
        }

        return 'Server temporarily unavailable. Please try again.';
    }

    /**
     * Fallback to Anthropic-compatible endpoint (e.g. Z.ai glm-5.3) when primary model fails.
     */
    private function callAnthropicFallback(string $message, string $systemPrompt): ?string
    {
        $token = config('services.anthropic_fallback.token');
        $baseUrl = rtrim((string)config('services.anthropic_fallback.base_url', 'https://api.z.ai/api/anthropic'), '/');
        $model = config('services.anthropic_fallback.model', 'glm-5.3');

        if (empty($token)) {
            return null;
        }

        try {
            $response = Http::withHeaders([
                'x-api-key' => $token,
                'anthropic-version' => '2023-06-01',
                'Content-Type' => 'application/json',
            ])->timeout(30)->post($baseUrl . '/v1/messages', [
                'model' => $model,
                'system' => $systemPrompt,
                'messages' => [
                    ['role' => 'user', 'content' => $message],
                ],
                'temperature' => 0.3,
                'max_tokens' => 500,
            ]);

            if ($response->status() === 200) {
                $data = $response->json();
                foreach ($data['content'] ?? [] as $block) {
                    if (($block['type'] ?? '') === 'text' && !empty($block['text'])) {
                        return $this->cleanResponse($block['text']);
                    }
                }
            }
        } catch (\Exception $e) {
            // Fall through to local Ollama fallback
        }

        return null;
    }

    private ?string $lastOcrText = null;

    /**
     * Tier 3 local fallback using Ollama: glm-ocr for image text extraction + qwen3.5:4b for chat/actions.
     */
    private function callOllamaFallback(string $message, string $systemPrompt, ?string $imageDataUrl = null): ?string
    {
        $host = rtrim((string)config('services.ollama.host', 'http://127.0.0.1:11434'), '/');
        $chatModel = config('services.ollama.chat_model', 'qwen3.5:4b');
        $ocrModel = config('services.ollama.ocr_model', 'glm-ocr');

        $userPrompt = $message;
        $this->lastOcrText = null;

        if ($imageDataUrl && preg_match('/^data:[^;]+;base64,(.+)$/', $imageDataUrl, $m)) {
            try {
                $ocrRes = Http::timeout(60)->post($host . '/api/chat', [
                    'model' => $ocrModel,
                    'messages' => [[
                        'role' => 'user',
                        'content' => 'Text Recognition: Transcribe every single line, word, and digit from this image verbatim, including handwritten phone numbers, names, emails, policy numbers, and amounts.',
                        'images' => [$m[1]],
                    ]],
                    'stream' => false,
                    'keep_alive' => -1,
                ]);

                if ($ocrRes->status() === 200) {
                    $ocrText = trim((string)($ocrRes->json()['message']['content'] ?? ''));
                    if ($ocrText !== '') {
                        $this->lastOcrText = $ocrText;
                        $userPrompt = "Extracted text from uploaded image (include all extracted fields like Name, Phone, Email, Amount when answering):\n{$ocrText}\n\nUser request: {$message}";
                    }
                }
            } catch (\Exception $e) {
                return null;
            }
        }

        try {
            $chatRes = Http::timeout(90)->post($host . '/api/chat', [
                'model' => $chatModel,
                'messages' => [
                    ['role' => 'system', 'content' => $systemPrompt],
                    ['role' => 'user', 'content' => $userPrompt],
                ],
                'stream' => false,
                'think' => false,
                'keep_alive' => -1,
                'options' => [
                    'temperature' => 0.3,
                    'num_predict' => 500,
                ],
            ]);

            if ($chatRes->status() === 200) {
                $content = trim((string)($chatRes->json()['message']['content'] ?? ''));
                if ($content !== '') {
                    return $this->cleanResponse($content);
                }
            }
        } catch (\Exception $e) {
            // All 3 tiers failed
        }

        return null;
    }

    private function cleanResponse($content)
    {
        // Remove all thinking blocks
        $content = str_replace(['<think>', '</think>', '[THINKING]', '[/THINKING]'], '', $content);
        
        // Remove lines starting with internal references or meta-comments
        $lines = explode("\n", $content);
        $cleanLines = [];
        foreach ($lines as $line) {
            $trimmed = trim($line);
            // Skip lines that are internal notes or meta-comments about user intent
            if (preg_match('/^(The user just said|The user is|I should|I will|They have|They already|I need|Based on|The system|I understand|Since the user|Looking at|So I|If the user|I should respond|per my instructions|as per my)/i', $trimmed)) {
                continue;
            }
            // Skip if line contains any internal thinking phrases
            if (stripos($trimmed, 'The user just said') !== false || 
                stripos($trimmed, 'I should respond') !== false ||
                stripos($trimmed, 'as Pragati') !== false ||
                stripos($trimmed, 'The user is identified') !== false ||
                stripos($trimmed, 'Let me see') !== false || 
                stripos($trimmed, 'Let me check') !== false ||
                stripos($trimmed, 'I will respond') !== false ||
                stripos($trimmed, 'Since they said') !== false ||
                stripos($trimmed, 'They said') !== false ||
                stripos($trimmed, 'In English') !== false ||
                stripos($trimmed, 'in Bengali') !== false ||
                stripos($trimmed, 'in English') !== false ||
                stripos($trimmed, 'without a clear') !== false ||
                stripos($trimmed, 'quite ambiguous') !== false ||
                stripos($trimmed, 'naturally and offer') !== false ||
                stripos($trimmed, 'welcoming manner') !== false ||
                stripos($trimmed, 'identified as') !== false ||
                stripos($trimmed, 'friendly') !== false) {
                continue;
            }
            $cleanLines[] = $line;
        }
        $content = implode("\n", $cleanLines);
        
        // Clean up multiple newlines
        $content = preg_replace("/\n{3,}/", "\n\n", $content);
        
        return trim($content);
    }
}
