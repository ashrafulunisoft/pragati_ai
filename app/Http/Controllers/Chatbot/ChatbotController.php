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

        $message = trim((string)$request->input('message', ''));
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
        } // end text-only fast paths

        // Build user context
        if ($user) {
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

            $ordersInfo = $orders->map(function($order) {
                $claimed = (float)Claim::where('order_id', $order->id)->where('status', '!=', 'rejected')->sum('claim_amount');
                $coverage = (float)$order->package->coverage_amount;
                $remaining = max(0, $coverage - $claimed);
                return "Order #{$order->id}: {$order->package->name} | Policy: {$order->policy_number} | Status: {$order->status} | Coverage: ৳{$coverage} | Claimed: ৳{$claimed} | Remaining: ৳{$remaining}";
            })->implode("\n");

            $claimsInfo = $claims->map(function($claim) {
                return "Claim #{$claim->claim_number}: {$claim->package->name} | Amount: ৳{$claim->claim_amount} | Status: {$claim->status}";
            })->implode("\n");

            $userContext = "User ID: {$user->id}, Name: {$user->name}\n\nYOUR POLICIES:\n" . ($ordersInfo ?: "No policies yet.") . "\n\nYOUR CLAIMS:\n" . ($claimsInfo ?: "No claims yet.") . "\n\nUser asks in Bengali or English. Respond in same language.";
        } else {
            $userContext = "User is NOT logged in. Ask to login first.";
        }

        $packages = InsurancePackage::where('is_active', true)->orderBy('id')->get();
        $packagesInfo = $packages->map(function($pkg) {
            return "Package {$pkg->id}: {$pkg->name} | Price: ৳{$pkg->price} | Coverage: ৳{$pkg->coverage_amount} | {$pkg->duration_months} months";
        })->implode("\n");

        $allContext = $userContext . "\n\nAVAILABLE PACKAGES:\n" . $packagesInfo;

        $promptMessage = $message !== ''
            ? $message
            : 'Analyze this image and extract any insurance package order or claim details (package name/id, policy number, bill amount, reason).';

        $reply = $this->callMiniMax($promptMessage, $allContext, $imageDataUrl);
        if ($actionReply = $this->executeAiAction($reply, $user->id)) {
            session()->forget('chatbot_pending');
            return response()->json(['reply' => $actionReply]);
        }

        return response()->json(['reply' => $reply]);
    }

    /**
     * Match claim creation intent across English, Bengali, and Banglish phrasing,
     * resolving either an Order ID (#5) or Policy Number (PL-2026-...).
     */
    private function resolveClaimIntent(string $message, int $userId): ?string
    {
        $hasClaimWord = preg_match('/\b(claim|cliam|claims|cliams)\b|ক্লেইম|দাবি/iu', $message);
        $hasActionWord = preg_match('/\b(file|create|submit|make|apply|request|add|new|open|koro|korbo|korte|chai|cai|dao|dibo)\b|করো|করতে|চাই|দাও|জমা/iu', $message);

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
        if (preg_match('/(?:package|pakeg|pkg|pack|plan|policy|polisy|প্যাকেজ|পলিসি)\s*(?:number|no|#|:)?\s*(\d+)/iu', $message, $matches)
            || preg_match('/(?:buy|purchase|order|ordar|get|take|nite|nibo|kinbo|kinte|chalu|কিনতে|নিতে|অর্ডার)\s+(?:a\s+|the\s+)?(?:package|pakeg|pkg|pack|plan|policy|polisy|প্যাকেজ|পলিসি)?\s*(?:#|no|number)?\s*(\d+)/iu', $message, $matches)) {
            session()->forget('chatbot_pending');
            return $this->createOrder($userId, (int)$matches[1]);
        }

        // Skip status/verification questions ("amr order kora hoyce ?")
        if (preg_match('/\b(hoyce|hoise|status|ache|complete|parbo)\b|হয়েছে|আছে|কিনা|\?$/iu', $message)) {
            return null;
        }

        $hasBuyIntent = preg_match('/\b(?:want|need|like)\s+(?:to\s+)?(?:buy|purchase|get|order|ordar|take)\b/i', $message)
            || preg_match('/(?:buy|purchase|order|ordar|get|take|package|pakeg|plan|policy|polisy|প্যাকেজ|পলিসি).*(?:nite|nibo|kinbo|kinte|chai|cai|chay|koro|korbo|chalu|নিতে|কিনতে|চাই|করো)/iu', $message)
            || preg_match('/(?:nite|nibo|kinbo|kinte|নিতে|কিনতে)\s+(?:chai|cai|chay|চাই)/iu', $message);

        if (!$hasBuyIntent) {
            return null;
        }

        $packages = InsurancePackage::where('is_active', true)->orderBy('id')->get();

        foreach ($packages as $pkg) {
            if (stripos($message, $pkg->name) !== false) {
                session()->forget('chatbot_pending');
                return $this->createOrder($userId, $pkg->id);
            }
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
        if (preg_match('/\[\[ACTION:CREATE_ORDER\|package_id=(\d+)(?:\]\])?/i', $reply, $m)) {
            return $this->createOrder($userId, (int)$m[1]);
        }

        if (preg_match('/\[\[ACTION:CREATE_CLAIM\|order_id=(\d+)\|amount=([\d.]+)\|reason=([^\]]*)(?:\]\])?/i', $reply, $m)) {
            $reason = trim($m[3]) ?: 'Claim requested via chat';
            return $this->createClaim($userId, (int)$m[1], (float)$m[2], $reason);
        }

        return null;
    }

    private function createOrder($userId, $packageId)
    {
        DB::beginTransaction();
        try {
            $package = InsurancePackage::find($packageId);
            if (!$package) {
                return 'Package not found. Please select a valid package number (1, 2, or 3).';
            }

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

            return "Policy Created Successfully!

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
        
        if (empty($apiKey)) {
            return 'Error: MiniMax API key not configured.';
        }

        $userContent = $imageDataUrl
            ? [
                ['type' => 'text', 'text' => $message],
                ['type' => 'image_url', 'image_url' => ['url' => $imageDataUrl]],
            ]
            : $message;

        $imageInstruction = $imageDataUrl
            ? " An image is attached: extract package/policy/bill/receipt/prescription details from the image. If it clearly shows a medical bill/receipt/claim document and the user has an active policy in YOUR POLICIES (use the matching policy, or the only active policy if just one exists), output ONLY [[ACTION:CREATE_CLAIM|order_id=<id>|amount=<extracted_total_or_0>|reason=<short_summary>]]. If it clearly shows a package to buy from AVAILABLE PACKAGES, output ONLY [[ACTION:CREATE_ORDER|package_id=<id>]]. Otherwise summarize the extracted details and ask how to proceed."
            : "";

        try {
            $response = Http::withHeaders([
                'Authorization' => 'Bearer ' . $apiKey,
                'Content-Type' => 'application/json',
            ])->timeout(30)->post($host . '/v1/chat/completions', [
                'model' => $model,
                'messages' => [
                    [
                        'role' => 'system',
                        'content' => "You are Unisoft AI Insurance Assistant. Be friendly and helpful. Give SHORT, DIRECT answers. Never show internal thinking or notes. Never explain what you are doing. Just give the answer. Speak naturally like a human. If the user is clearly requesting to BUY/ORDER a specific package from AVAILABLE PACKAGES (and NOT asking a question), reply ONLY with: [[ACTION:CREATE_ORDER|package_id=<id>]]. If the user is clearly requesting to FILE/SUBMIT a claim for a specific active order from YOUR POLICIES (and NOT asking a question), reply ONLY with: [[ACTION:CREATE_CLAIM|order_id=<id>|amount=<number_or_0>|reason=<short_reason>]]." . $imageInstruction . " " . $userContext
                    ],
                    [
                        'role' => 'user',
                        'content' => $userContent
                    ]
                ],
                'temperature' => 0.3,
                'max_tokens' => 500
            ]);

            $status = $response->status();

            if ($status === 200) {
                $data = $response->json();
                if (isset($data['choices']) && count($data['choices']) > 0) {
                    $content = $data['choices'][0]['message']['content'];
                    return $this->cleanResponse($content);
                }
                return 'Error: Empty response.';
            }

            return 'Server temporarily unavailable. Please try again.';
            
        } catch (\Exception $e) {
            return 'Error: ' . $e->getMessage();
        }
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
