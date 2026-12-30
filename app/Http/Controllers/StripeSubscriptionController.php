<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use App\Models\Subscription;
use App\Models\User;
use Stripe\Stripe;
use Stripe\PaymentIntent;
use Stripe\SetupIntent;
use Stripe\Subscription as StripeApiSubscription;
use Stripe\Product;
use Stripe\Customer;
use Stripe\Webhook;
use Carbon\Carbon;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use App\Mail\SubscriptionConfirmationMail;
use App\Mail\RegistrationAcknowledgementMail;
use App\Mail\AdminTenantReadyForReviewMail;
use App\Jobs\ProvisionOpenEmrTenantJob;

class StripeSubscriptionController extends Controller
{
    public function __construct()
    {
        $stripeSecret = config('services.stripe.secret') ?? env('STRIPE_SECRET_KEY');
        Stripe::setApiKey($stripeSecret);
    }

    /**
     * Dynamic Admin Login querying auraemr database users table
     */
    public function adminLogin(Request $request)
    {
        $request->validate([
            'email' => 'required|email',
            'password' => 'required|string',
        ]);

        $user = User::where('email', $request->email)->first();

        if ($user && Hash::check($request->password, $user->password) && $user->is_admin) {
            return response()->json([
                'success' => true,
                'message' => 'Admin authentication successful',
                'user' => [
                    'id' => $user->id,
                    'name' => $user->name,
                    'email' => $user->email,
                ],
                'token' => 'carelioemr_admin_token_' . md5($user->email . time())
            ]);
        }

        return response()->json([
            'success' => false,
            'message' => 'Invalid credentials'
        ], 401);
    }

    /**
     * Start a 3-Month Free Trial without requiring card details.
     */
    public function startFreeTrial(Request $request)
    {
        $normalizedEmail = strtolower(trim((string) $request->email));
        $request->merge(['email' => $normalizedEmail]);

        $request->validate([
            'doctor_name' => 'required|string|max:255',
            'email' => $this->subscriptionEmailRules(),
            'site_name' => 'nullable|string|max:255',
            'practice_type' => 'nullable|string',
            'region' => 'nullable|string',
            'billing_cycle' => 'nullable|in:monthly,yearly',
        ]);

        try {
            $billingCycle = $request->billing_cycle === 'yearly' ? 'yearly' : 'monthly';
            $plan = $this->getSubscriptionPlan($billingCycle);
            $siteName = trim((string) $request->site_name) ?: (($request->doctor_name ?? 'Doctor') . ' Practice');

            $subscription = Subscription::create($this->filterSubscriptionPayload([
                'doctor_name' => $request->doctor_name,
                'site_name' => $siteName,
                'email' => $request->email,
                'practice_type' => $request->practice_type ?? 'General Practice',
                'region' => $request->region ?? 'LC',
                'amount' => $plan['amount_decimal'],
                'currency' => 'usd',
                'payment_status' => 'trialing',
                'stripe_status' => 'trialing',
                'provision_status' => 'pending',
                'review_status' => 'pending_review',
                'setup_cost_status' => 'setup_cost_additional_billed_separately',
                'billing_cycle' => $billingCycle,
                'billing_interval_months' => $plan['interval_months'],
                'discount_amount' => $plan['discount_amount'],
                'paid_at' => Carbon::now(),
            ]));

            Subscription::where('email', $subscription->email)
                ->where('payment_status', 'pending')
                ->where('id', '!=', $subscription->id)
                ->delete();

            $this->queuePendingReviewNotifications($subscription);

            return response()->json([
                'success' => true,
                'message' => '3-month free trial registered (no card required). Your request is pending admin approval.',
                'subscriber' => $subscription->fresh(),
                'trial_end' => Carbon::now()->addDays(90)->toDateString(),
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Prepare a pending subscription record for Stripe Buy Button (Publishable Key Only).
     */
    public function prepareBuyButton(Request $request)
    {
        $normalizedEmail = strtolower(trim((string) $request->email));
        $request->merge(['email' => $normalizedEmail]);

        $request->validate([
            'doctor_name' => 'required|string|max:255',
            'email' => $this->subscriptionEmailRules(),
            'site_name' => 'nullable|string|max:255',
            'practice_type' => 'nullable|string',
            'region' => 'nullable|string',
            'billing_cycle' => 'nullable|in:monthly,yearly',
        ]);

        try {
            $billingCycle = $request->billing_cycle === 'yearly' ? 'yearly' : 'monthly';
            $plan = $this->getSubscriptionPlan($billingCycle);
            $siteName = trim((string) $request->site_name) ?: (($request->doctor_name ?? 'Doctor') . ' Practice');

            $subscription = Subscription::updateOrCreate(
                [
                    'email' => $request->email,
                    'payment_status' => 'pending',
                ],
                $this->filterSubscriptionPayload([
                    'doctor_name' => $request->doctor_name,
                    'site_name' => $siteName,
                    'email' => $request->email,
                    'practice_type' => $request->practice_type ?? 'General Practice',
                    'region' => $request->region ?? 'CB',
                    'amount' => $plan['amount_decimal'],
                    'currency' => 'usd',
                    'payment_status' => 'pending',
                    'stripe_status' => 'pending',
                    'provision_status' => 'pending',
                    'review_status' => 'pending_review',
                    'setup_cost_status' => 'setup_cost_additional_billed_separately',
                    'billing_cycle' => $billingCycle,
                    'billing_interval_months' => $plan['interval_months'],
                    'discount_amount' => $plan['discount_amount'],
                ])
            );

            $buyButtonId = $billingCycle === 'yearly'
                ? config('services.stripe.buy_button_yearly')
                : config('services.stripe.buy_button_monthly');

            return response()->json([
                'success' => true,
                'subscription_id' => $subscription->id,
                'email' => $subscription->email,
                'billing_cycle' => $billingCycle,
                'publishable_key' => config('services.stripe.key'),
                'buy_button_id' => $buyButtonId,
            ]);
        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Create Stripe Payment Intent & record initial subscriber dynamically
     */
    public function createPaymentIntent(Request $request)
    {
        $normalizedEmail = strtolower(trim((string) $request->email));
        $request->merge(['email' => $normalizedEmail]);

        $request->validate([
            'doctor_name' => 'required|string|max:255',
            'email' => $this->subscriptionEmailRules(),
            'site_name' => 'nullable|string|max:255',
            'practice_type' => 'nullable|string',
            'region' => 'nullable|string',
            'billing_cycle' => 'nullable|in:monthly,yearly',
        ]);

        try {
            $billingCycle = $request->billing_cycle === 'yearly' ? 'yearly' : 'monthly';
            $plan = $this->getSubscriptionPlan($billingCycle);
            $siteName = trim((string) $request->site_name) ?: (($request->doctor_name ?? 'Doctor') . ' Practice');

            $amount = $plan['amount_cents'];
            $currency = 'usd';

            // 1. Create or Find Stripe Customer dynamically
            $customers = Customer::all(['email' => $request->email, 'limit' => 1]);
            if (count($customers->data) > 0) {
                $customer = $customers->data[0];
            } else {
                $customer = Customer::create([
                    'email' => $request->email,
                    'name' => $request->doctor_name,
                    'metadata' => [
                        'site_name' => $siteName,
                        'practice_type' => $request->practice_type ?? 'General Practice',
                        'region' => $request->region ?? 'LC',
                    ]
                ]);
            }

            // 2. Create Stripe SetupIntent for 3-Month Free Trial ($0 due today)
            $setupIntent = SetupIntent::create([
                'customer' => $customer->id,
                'usage' => 'off_session',
                'payment_method_types' => ['card'],
                'description' => $plan['description'] . " - {$request->doctor_name}",
                'metadata' => [
                    'subscriber_name' => $request->doctor_name,
                    'site_name' => $siteName,
                    'practice_type' => $request->practice_type ?? 'General Practice',
                    'region' => $request->region ?? 'LC',
                    'billing_cycle' => $billingCycle,
                    'billing_interval_months' => (string) $plan['interval_months'],
                    'discount_amount' => number_format($plan['discount_amount'], 2, '.', ''),
                    'trial_period_days' => '90',
                    'setup_cost_note' => 'Setup cost will be an additional cost'
                ],
            ]);

            // 3. Update existing pending attempt or create new subscriber record dynamically
            $subscription = Subscription::where('email', $request->email)
                ->where('payment_status', 'pending')
                ->first();

            if ($subscription) {
                $subscription->update($this->filterSubscriptionPayload([
                    'doctor_name' => $request->doctor_name,
                    'site_name' => $siteName,
                    'practice_type' => $request->practice_type ?? 'General Practice',
                    'region' => $request->region ?? 'LC',
                    'stripe_customer_id' => $customer->id,
                    'stripe_payment_intent_id' => $setupIntent->id,
                    'amount' => $plan['amount_decimal'],
                    'billing_cycle' => $billingCycle,
                    'billing_interval_months' => $plan['interval_months'],
                    'discount_amount' => $plan['discount_amount'],
                    'updated_at' => Carbon::now(),
                ]));
            } else {
                $subscription = Subscription::create($this->filterSubscriptionPayload([
                    'doctor_name' => $request->doctor_name,
                    'site_name' => $siteName,
                    'email' => $request->email,
                    'practice_type' => $request->practice_type ?? 'General Practice',
                    'region' => $request->region ?? 'LC',
                    'stripe_customer_id' => $customer->id,
                    'stripe_payment_intent_id' => $setupIntent->id,
                    'amount' => $plan['amount_decimal'],
                    'currency' => 'usd',
                    'payment_status' => 'pending',
                    'provision_status' => 'pending',
                    'review_status' => 'pending_review',
                    'setup_cost_status' => 'setup_cost_additional_billed_separately',
                    'billing_cycle' => $billingCycle,
                    'billing_interval_months' => $plan['interval_months'],
                    'discount_amount' => $plan['discount_amount'],
                ]));
            }

            return response()->json([
                'clientSecret' => $setupIntent->client_secret,
                'setupIntentId' => $setupIntent->id,
                'subscriptionId' => $subscription->id,
                'customerId' => $customer->id,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Confirm Payment & Dispatch Asynchronous OpenEMR Tenant Provisioning Job!
     */
    public function confirmPayment(Request $request)
    {
        $request->validate([
            'setup_intent_id' => 'required_without:payment_intent_id|string',
            'payment_intent_id' => 'required_without:setup_intent_id|string',
        ]);

        try {
            $intentId = (string) ($request->setup_intent_id ?: $request->payment_intent_id);
            $isSetupIntent = str_starts_with($intentId, 'seti_') || $request->filled('setup_intent_id');

            if ($isSetupIntent) {
                $setupIntent = SetupIntent::retrieve($intentId);
                if ($setupIntent->status !== 'succeeded') {
                    return response()->json(['error' => 'Card setup is not complete.'], 422);
                }

                $customerId = (string) $setupIntent->customer;
                $paymentMethodId = (string) $setupIntent->payment_method;
                $customer = Customer::retrieve($customerId);
                $receiptEmail = strtolower(trim((string) ($customer->email ?? $request->email ?? '')));

                if ($receiptEmail !== '') {
                    $duplicateSubscription = $this->findActiveSubscriptionByEmail($receiptEmail, $intentId);
                    if ($duplicateSubscription) {
                        return response()->json([
                            'error' => $this->duplicateEmailMessage(),
                            'subscription_id' => $duplicateSubscription->id,
                        ], 409);
                    }
                }

                // Set default payment method for off-session recurring invoices after the 90-day trial
                Customer::update($customerId, [
                    'invoice_settings' => ['default_payment_method' => $paymentMethodId],
                ]);

                $billingCycle = ($setupIntent->metadata->billing_cycle ?? 'monthly') === 'yearly' ? 'yearly' : 'monthly';
                $plan = $this->getSubscriptionPlan($billingCycle);
                $checkoutMode = $request->input('checkout_mode', 'buy');

                $subParams = [
                    'customer' => $customerId,
                    'default_payment_method' => $paymentMethodId,
                    'items' => $this->resolveSubscriptionItems($billingCycle, $plan),
                    'payment_settings' => [
                        'save_default_payment_method' => 'on_subscription',
                    ],
                    'metadata' => [
                        'subscriber_name' => $setupIntent->metadata->subscriber_name ?? $request->doctor_name ?? 'Doctor',
                        'site_name' => $setupIntent->metadata->site_name ?? $request->site_name ?? '',
                        'billing_cycle' => $billingCycle,
                    ],
                ];
                if ($checkoutMode === 'trial') {
                    $subParams['trial_period_days'] = 90;
                }

                $stripeSub = StripeApiSubscription::create($subParams);

                $subscription = Subscription::where('stripe_payment_intent_id', $intentId)->first();
                if (!$subscription && $receiptEmail !== '') {
                    $subscription = Subscription::where('email', $receiptEmail)
                        ->where('payment_status', 'pending')
                        ->first();
                }

                $subStatus = $stripeSub->status ?: 'trialing';
                $payload = [
                    'doctor_name' => $setupIntent->metadata->subscriber_name ?? $request->doctor_name ?? 'Doctor',
                    'site_name' => $setupIntent->metadata->site_name ?? $request->site_name ?? null,
                    'email' => $receiptEmail ?: $request->email,
                    'practice_type' => $setupIntent->metadata->practice_type ?? 'General Practice',
                    'region' => $setupIntent->metadata->region ?? 'LC',
                    'stripe_customer_id' => $customerId,
                    'stripe_payment_intent_id' => $intentId,
                    'stripe_subscription_id' => $stripeSub->id,
                    'stripe_status' => $subStatus,
                    'amount' => $plan['amount_decimal'],
                    'currency' => 'usd',
                    'payment_status' => $subStatus,
                    'provision_status' => 'pending',
                    'review_status' => 'pending_review',
                    'setup_cost_status' => 'setup_cost_additional_billed_separately',
                    'billing_cycle' => $billingCycle,
                    'billing_interval_months' => $plan['interval_months'],
                    'discount_amount' => $plan['discount_amount'],
                    'paid_at' => Carbon::now(),
                ];

                if (!$subscription) {
                    $subscription = Subscription::create($this->filterSubscriptionPayload($payload));
                } else {
                    $subscription->update($this->filterSubscriptionPayload([
                        'stripe_payment_intent_id' => $intentId,
                        'stripe_subscription_id' => $stripeSub->id,
                        'stripe_status' => $subStatus,
                        'site_name' => $subscription->site_name ?: $payload['site_name'],
                        'amount' => $plan['amount_decimal'],
                        'payment_status' => $subStatus,
                        'billing_cycle' => $billingCycle,
                        'billing_interval_months' => $plan['interval_months'],
                        'discount_amount' => $plan['discount_amount'],
                        'paid_at' => Carbon::now(),
                    ]));
                }

                if ($subscription->email) {
                    Subscription::where('email', $subscription->email)
                        ->where('payment_status', 'pending')
                        ->where('id', '!=', $subscription->id)
                        ->delete();
                }

                $this->queuePendingReviewNotifications($subscription);

                return response()->json([
                    'success' => true,
                    'message' => '3-month free trial registered ($0.00 charged today). Your request is pending admin approval.',
                    'subscriber' => $subscription->fresh(),
                    'stripe_subscription_id' => $stripeSub->id,
                    'trial_end' => $stripeSub->trial_end ? Carbon::createFromTimestamp($stripeSub->trial_end)->toDateString() : null,
                    'openemr_site_url' => $subscription->openemr_site_url,
                    'tenant_slug' => $subscription->tenant_slug,
                    'openemr_database' => $subscription->openemr_database,
                ]);
            }

            $intent = PaymentIntent::retrieve($intentId);
            $receiptEmail = strtolower(trim((string) ($intent->receipt_email ?? $request->email ?? '')));

            if ($intent->status === 'succeeded' && $receiptEmail !== '') {
                $duplicateSubscription = $this->findActiveSubscriptionByEmail(
                    $receiptEmail,
                    (string) $request->payment_intent_id
                );

                if ($duplicateSubscription) {
                    return response()->json([
                        'error' => $this->duplicateEmailMessage(),
                        'subscription_id' => $duplicateSubscription->id,
                    ], 409);
                }
            }

            $subscription = Subscription::where('stripe_payment_intent_id', $request->payment_intent_id)->first();

            if (!$subscription && isset($intent->receipt_email)) {
                $subscription = Subscription::where('email', $intent->receipt_email)
                    ->where('payment_status', 'pending')
                    ->first();
            }

            if (!$subscription) {
                $subscription = Subscription::create($this->filterSubscriptionPayload([
                    'doctor_name' => $intent->metadata->subscriber_name ?? $request->doctor_name ?? 'Doctor',
                    'site_name' => $intent->metadata->site_name ?? $request->site_name ?? null,
                    'email' => $intent->receipt_email ?? $request->email,
                    'practice_type' => $intent->metadata->practice_type ?? 'General Practice',
                    'region' => $intent->metadata->region ?? 'LC',
                    'stripe_customer_id' => $intent->customer,
                    'stripe_payment_intent_id' => $intent->id,
                    'amount' => ($intent->amount_received ?? $intent->amount ?? 6000) / 100,
                    'currency' => 'usd',
                    'payment_status' => $intent->status === 'succeeded' ? 'succeeded' : $intent->status,
                    'provision_status' => 'pending',
                    'review_status' => 'pending_review',
                    'setup_cost_status' => 'setup_cost_additional_billed_separately',
                    'billing_cycle' => $intent->metadata->billing_cycle ?? 'monthly',
                    'billing_interval_months' => (int) ($intent->metadata->billing_interval_months ?? 1),
                    'discount_amount' => (float) ($intent->metadata->discount_amount ?? 0),
                    'paid_at' => $intent->status === 'succeeded' ? Carbon::now() : null,
                ]));
            } else {
                $subscription->update($this->filterSubscriptionPayload([
                    'stripe_payment_intent_id' => $intent->id,
                    'site_name' => $subscription->site_name ?: ($intent->metadata->site_name ?? $request->site_name ?? null),
                    'amount' => ($intent->amount_received ?? $intent->amount ?? ((float) $subscription->amount * 100)) / 100,
                    'payment_status' => $intent->status === 'succeeded' ? 'succeeded' : $intent->status,
                    'billing_cycle' => $intent->metadata->billing_cycle ?? $subscription->billing_cycle ?? 'monthly',
                    'billing_interval_months' => (int) ($intent->metadata->billing_interval_months ?? $subscription->billing_interval_months ?? 1),
                    'discount_amount' => (float) ($intent->metadata->discount_amount ?? $subscription->discount_amount ?? 0),
                    'paid_at' => $intent->status === 'succeeded' ? Carbon::now() : $subscription->paid_at,
                ]));
            }

            // Cleanup orphaned pending attempts
            if ($intent->status === 'succeeded' && $subscription->email) {
                Subscription::where('email', $subscription->email)
                    ->where('payment_status', 'pending')
                    ->where('id', '!=', $subscription->id)
                    ->delete();
            }

            if ($intent->status === 'succeeded') {
                $this->queuePendingReviewNotifications($subscription);
            }

            return response()->json([
                'success' => true,
                'message' => 'Payment confirmed. Your request is pending admin approval.',
                'subscriber' => $subscription->fresh(),
                'openemr_site_url' => $subscription->openemr_site_url,
                'tenant_slug' => $subscription->tenant_slug,
                'openemr_database' => $subscription->openemr_database,
            ]);

        } catch (\Exception $e) {
            return response()->json(['error' => $e->getMessage()], 500);
        }
    }

    /**
     * Get List of All Subscribers from Database dynamically
     */
    public function getSubscribers()
    {
        $subscribers = Subscription::orderBy('created_at', 'desc')->get();
        return response()->json([
            'count' => $subscribers->count(),
            'subscribers' => $subscribers
        ]);
    }

    protected function resolveSubscriptionItems(string $billingCycle, array $plan): array
    {
        $configuredPriceId = $billingCycle === 'yearly'
            ? config('services.stripe.price_yearly')
            : config('services.stripe.price_monthly');

        if (!empty($configuredPriceId)) {
            return [['price' => $configuredPriceId]];
        }

        $product = Product::create([
            'name' => $billingCycle === 'yearly'
                ? 'CarelioEMR Cloud Platform (Yearly)'
                : 'CarelioEMR Cloud Platform (Monthly)',
        ]);

        return [[
            'price_data' => [
                'currency' => 'usd',
                'product' => $product->id,
                'unit_amount' => $plan['amount_cents'],
                'recurring' => [
                    'interval' => $billingCycle === 'yearly' ? 'year' : 'month',
                ],
            ],
        ]];
    }

    /**
     * Handle Stripe webhook events for recurring billing & trial conversions.
     */
    public function handleWebhook(Request $request)
    {
        $payload = $request->getContent();
        $sigHeader = $request->header('Stripe-Signature');
        $webhookSecret = config('services.stripe.webhook_secret');

        try {
            $event = !empty($webhookSecret)
                ? Webhook::constructEvent($payload, (string) $sigHeader, $webhookSecret)
                : json_decode($payload, false, 512, JSON_THROW_ON_ERROR);
        } catch (\Throwable $e) {
            return response()->json(['error' => 'Invalid webhook payload: ' . $e->getMessage()], 400);
        }

        $type = $event->type ?? '';
        $object = $event->data->object ?? null;

        if ($object && in_array($type, ['customer.subscription.updated', 'customer.subscription.deleted'], true)) {
            $sub = Subscription::where('stripe_subscription_id', $object->id ?? '')->first();
            if ($sub) {
                $sub->update($this->filterSubscriptionPayload([
                    'stripe_status' => $object->status ?? $sub->stripe_status,
                    'payment_status' => $object->status ?? $sub->payment_status,
                ]));
            }
        } elseif ($object && $type === 'invoice.payment_succeeded' && !empty($object->subscription)) {
            $sub = Subscription::where('stripe_subscription_id', $object->subscription)->first();
            if ($sub) {
                $sub->update($this->filterSubscriptionPayload([
                    'stripe_status' => 'active',
                    'payment_status' => 'succeeded',
                    'paid_at' => Carbon::now(),
                ]));
            }
        } elseif ($object && $type === 'invoice.payment_failed' && !empty($object->subscription)) {
            $sub = Subscription::where('stripe_subscription_id', $object->subscription)->first();
            if ($sub) {
                $sub->update($this->filterSubscriptionPayload([
                    'stripe_status' => 'past_due',
                    'payment_status' => 'past_due',
                ]));
            }
        }

        return response()->json(['received' => true]);
    }

    protected function getSubscriptionPlan(string $billingCycle): array
    {
        if ($billingCycle === 'yearly') {
            return [
                'amount_cents' => 66000,
                'amount_decimal' => 660.00,
                'discount_amount' => 60.00,
                'interval_months' => 12,
                'description' => 'CarelioEMR Yearly Subscription (3-Month Free Trial, then $660/year, $60 discount)',
            ];
        }

        return [
            'amount_cents' => 6000,
            'amount_decimal' => 60.00,
            'discount_amount' => 0.00,
            'interval_months' => 1,
            'description' => 'CarelioEMR Monthly Subscription (3-Month Free Trial, then $60/mo)',
        ];
    }

    protected function subscriptionEmailRules(): array
    {
        return [
            'required',
            'email:rfc,dns',
            function ($attribute, $value, $fail) {
                $normalized = strtolower(trim((string) $value));
                $domain = substr(strrchr($normalized, '@') ?: '', 1);

                $typoMap = [
                    'gmial.com' => 'gmail.com',
                    'gmai.com' => 'gmail.com',
                    'gamil.com' => 'gmail.com',
                    'gnail.com' => 'gmail.com',
                    'gmail.con' => 'gmail.com',
                    'gmail.cm' => 'gmail.com',
                    'yaho.com' => 'yahoo.com',
                    'yahoo.con' => 'yahoo.com',
                    'hotmal.com' => 'hotmail.com',
                    'outlok.com' => 'outlook.com',
                ];
                if (isset($typoMap[$domain])) {
                    $fail("Did you mean @{$typoMap[$domain]}? Please enter a valid email address.");
                    return;
                }

                $blockedDomains = [
                    'example.com', 'example.org', 'example.net', 'test.com', 'test.org',
                    'mailinator.com', 'tempmail.com', 'yopmail.com', 'guerrillamail.com',
                    '10minutemail.com', 'trashmail.com', 'fakeinbox.com',
                ];
                if (in_array($domain, $blockedDomains, true)) {
                    $fail('Please enter a real work or personal email address (test/disposable domains are not allowed).');
                    return;
                }

                if ($this->findActiveSubscriptionByEmail($normalized)) {
                    $fail($this->duplicateEmailMessage());
                }
            },
        ];
    }

    protected function findActiveSubscriptionByEmail(string $email, ?string $exceptPaymentIntentId = null): ?Subscription
    {
        $email = strtolower(trim($email));
        if ($email === '') {
            return null;
        }

        $hasCustomerEmail = Schema::hasColumn('subscriptions', 'customer_email');
        $hasStripeStatus = Schema::hasColumn('subscriptions', 'stripe_status');

        return Subscription::where(function ($query) use ($email, $hasCustomerEmail) {
                $query->whereRaw('LOWER(email) = ?', [$email]);

                if ($hasCustomerEmail) {
                    $query->orWhereRaw('LOWER(customer_email) = ?', [$email]);
                }
            })
            ->when($exceptPaymentIntentId, function ($query) use ($exceptPaymentIntentId) {
                $query->where(function ($q) use ($exceptPaymentIntentId) {
                    $q->whereNull('stripe_payment_intent_id')
                      ->orWhere('stripe_payment_intent_id', '!=', $exceptPaymentIntentId);
                });
            })
            ->where(function ($query) use ($hasStripeStatus) {
                $query->whereIn('payment_status', ['succeeded', 'paid', 'active', 'trialing'])
                    ->orWhereNotNull('paid_at')
                    ->orWhereIn('provision_status', ['provisioning', 'completed'])
                    ->orWhereNotNull('openemr_database')
                    ->orWhereIn('review_status', ['pending_review', 'approved', 'rejected']);

                if ($hasStripeStatus) {
                    $query->orWhereIn('stripe_status', ['active', 'trialing', 'incomplete']);
                }
            })
            ->orderByDesc('id')
            ->first();
    }

    protected function duplicateEmailMessage(): string
    {
        return 'This email address already has a CarelioEMR subscription. Please use a different email address or contact support.';
    }

    /**
     * Queue registration acknowledgement to the customer and review notification to admin.
     */
    protected function queuePendingReviewNotifications(Subscription $subscription): void
    {
        try {
            if ($subscription->email) {
                Mail::to($subscription->email)->queue(new RegistrationAcknowledgementMail($subscription));
            }
            $adminEmail = config('mail.carelio_internal_admin_email', 'nilesh.hake@nbhhealthsoft.com');
            if (!empty($adminEmail)) {
                Mail::to($adminEmail)->queue(new AdminTenantReadyForReviewMail($subscription));
            }
        } catch (\Exception $mailEx) {
            \Log::warning('Registration / admin notification mail error: ' . $mailEx->getMessage());
        }
    }

    /**
     * Some deployed databases lag behind the latest subscription columns.
     * Keep registration/payment writes compatible while migrations catch up.
     *
     * @param array<string,mixed> $payload
     * @return array<string,mixed>
     */
    protected function filterSubscriptionPayload(array $payload): array
    {
        static $columns = null;

        if ($columns === null) {
            $columns = collect(Schema::getColumnListing('subscriptions'))
                ->flip()
                ->all();
        }

        return array_filter(
            $payload,
            static fn (string $column): bool => isset($columns[$column]),
            ARRAY_FILTER_USE_KEY
        );
    }
}
