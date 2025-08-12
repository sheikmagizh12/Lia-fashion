<?php

namespace App\Services;

use App\Models\Transaction;
use App\Models\PaymentTransaction;
use App\Models\Order;
use App\Models\OrderItem;
use Razorpay\Api\Api;
use Exception;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class PaymentService
{
    private $razorpay;

    public function __construct()
    {
        // Log all Razorpay settings for debugging
        $allSettings = \App\Models\PaymentGatewaySetting::where('gateway_name', 'razorpay')->get();
        
        \Illuminate\Support\Facades\Log::info('All Razorpay settings:', [
            'total_settings' => $allSettings->count(),
            'settings' => $allSettings->map(function($setting) {
                return [
                    'id' => $setting->id,
                    'is_active' => $setting->is_active,
                    'is_sandbox' => $setting->is_sandbox,
                    'has_key_id' => !empty($setting->key_id),
                    'has_key_secret' => !empty($setting->key_secret)
                ];
            })
        ]);

        // Get active Razorpay settings from database
        $settings = \App\Models\PaymentGatewaySetting::where('gateway_name', 'razorpay')
            ->where('is_active', true)
            ->first();

        if (!$settings) {
            // Try to find any Razorpay setting and activate it
            $anySetting = \App\Models\PaymentGatewaySetting::where('gateway_name', 'razorpay')->first();
            if ($anySetting) {
                $anySetting->update(['is_active' => true]);
                $settings = $anySetting;
                \Illuminate\Support\Facades\Log::info('Activated existing Razorpay setting:', [
                    'setting_id' => $anySetting->id
                ]);
            } else {
                throw new \Exception('No active Razorpay settings found. Please configure Razorpay in the admin panel.');
            }
        }

        // Validate key format
        if (!$settings->validateRazorpayKeys()) {
            $mode = $settings->is_sandbox ? 'test' : 'live';
            throw new \Exception("Invalid Razorpay key format. Please ensure you're using the correct {$mode} mode credentials.");
        }

        $this->razorpay = new Api($settings->key_id, $settings->key_secret);
    }

    public function createPaymentOrder(Transaction $transaction)
    {
        try {
            $order = $this->razorpay->order->create([
                'amount' => $transaction->total_amount * 100, // Convert to paisa
                'currency' => 'INR',
                'receipt' => 'order_' . $transaction->id,
                'payment_capture' => 1
            ]);

            return PaymentTransaction::create([
                'order_id' => $transaction->id,
                'razorpay_order_id' => $order->id,
                'amount' => $transaction->total_amount,
                'status' => 'created'
            ]);
        } catch (Exception $e) {
            throw new Exception('Failed to create payment order: ' . $e->getMessage());
        }
    }

    public function createRazorpayOrder(array $orderData)
    {
        try {
            Log::info('Creating Razorpay order with data:', $orderData);

            // Validate the minimum required fields
            if (!isset($orderData['amount']) || !is_numeric($orderData['amount'])) {
                throw new Exception('Invalid amount provided');
            }

            $order = $this->razorpay->order->create([
                'amount' => (int)$orderData['amount'], // Amount should already be in paise
                'currency' => $orderData['currency'] ?? 'INR',
                'notes' => $orderData['notes'] ?? [],
                'receipt' => 'receipt_' . time(),
                'payment_capture' => 1
            ]);

            Log::info('Razorpay order created successfully:', [
                'order_id' => $order->id,
                'amount' => $order->amount,
                'currency' => $order->currency
            ]);

            return [
                'id' => $order->id,
                'amount' => $order->amount,
                'currency' => $order->currency,
                'status' => $order->status
            ];
        } catch (Exception $e) {
            Log::error('Failed to create Razorpay order: ' . $e->getMessage());
            Log::error($e->getTraceAsString());
            throw new Exception('Failed to create Razorpay order: ' . $e->getMessage());
        }
    }

    public function verifyPaymentSignature($attributes)
    {
        try {
            $this->razorpay->utility->verifyPaymentSignature($attributes);
            return true;
        } catch (Exception $e) {
            throw new Exception('Payment signature verification failed: ' . $e->getMessage());
        }
    }

    public function verifyRazorpayPayment($paymentId, $orderId, $signature)
    {
        try {
            $attributes = [
                'razorpay_payment_id' => $paymentId,
                'razorpay_order_id' => $orderId,
                'razorpay_signature' => $signature
            ];

            Log::info('Verifying Razorpay payment:', $attributes);

            $this->razorpay->utility->verifyPaymentSignature($attributes);
            
            Log::info('Payment verification successful');
            return true;
        } catch (Exception $e) {
            Log::error('Payment verification failed: ' . $e->getMessage());
            Log::error($e->getTraceAsString());
            throw new Exception('Payment signature verification failed: ' . $e->getMessage());
        }
    }

    public function getPaymentOrder($orderId)
    {
        try {
            return $this->razorpay->order->fetch($orderId);
        } catch (Exception $e) {
            Log::error('Failed to fetch payment order: ' . $e->getMessage());
            throw new Exception('Failed to fetch payment order: ' . $e->getMessage());
        }
    }

    /**
     * Verify and update payment status directly from Razorpay API
     * This method is used to resolve pending payment issues
     * 
     * @param string $paymentId - Razorpay payment ID
     * @param string $orderId - Razorpay order ID (optional)
     * @return array
     */
    public function verifyAndUpdatePayment($paymentId, $orderId = null)
    {
        try {
            Log::info('Starting direct payment verification:', [
                'payment_id' => $paymentId,
                'order_id' => $orderId
            ]);

            // 1. Fetch payment details from Razorpay
            $payment = $this->razorpay->payment->fetch($paymentId);
            
            Log::info('Payment details from Razorpay:', [
                'payment_id' => $payment->id,
                'status' => $payment->status,
                'amount' => $payment->amount,
                'currency' => $payment->currency,
                'order_id' => $payment->order_id ?? null
            ]);

            // 2. Check if payment is captured
            if ($payment->status === 'captured') {
                Log::info('Payment is captured, updating database');
                
                // 3. Find the payment transaction
                $paymentTransaction = PaymentTransaction::where('razorpay_payment_id', $paymentId)
                    ->orWhere('razorpay_order_id', $payment->order_id ?? $orderId)
                    ->first();

                if (!$paymentTransaction) {
                    Log::warning('Payment transaction not found in database', [
                        'payment_id' => $paymentId,
                        'order_id' => $payment->order_id ?? $orderId
                    ]);
                    return [
                        'status' => 'error',
                        'message' => 'Payment transaction not found in database'
                    ];
                }

                // 4. Update payment transaction and related records
                DB::beginTransaction();
                try {
                    // Update payment transaction
                    $paymentTransaction->update([
                        'razorpay_payment_id' => $paymentId,
                        'status' => 'completed'
                    ]);

                    // Update transaction
                    $transaction = $paymentTransaction->transaction;
                    if ($transaction) {
                        $transaction->update([
                            'payment_status' => 'Paid',
                            'transaction_type' => 'Online',
                            'payment_method' => 'Razorpay'
                        ]);

                        // Check if order exists, if not create it
                        $existingOrder = Order::where('payment_id', $paymentId)
                            ->orWhere('order_number', $transaction->order_number)
                            ->first();

                        if (!$existingOrder) {
                            Log::info('Creating order for verified payment');
                            
                            // Get metadata with cart items
                            $metadata = json_decode($paymentTransaction->metadata, true);
                            $cartItems = $metadata['items'] ?? [];

                            // Parse shipping cost, subtotal, and tax from transaction notes
                            $notes = $transaction->notes;
                            $shipping_cost = 0;
                            $subtotal = 0;
                            $tax = 0;
                            if ($notes) {
                                $notesArr = is_array($notes) ? $notes : json_decode($notes, true);
                                if (is_array($notesArr)) {
                                    $shipping_cost = $notesArr['shipping_charge'] ?? 0;
                                    $subtotal = $notesArr['subtotal'] ?? 0;
                                    $tax = $notesArr['tax'] ?? 0;
                                }
                            }

                            // Create order
                            $order = Order::create([
                                'user_id' => $transaction->user_id ?? $paymentTransaction->user_id,
                                'order_number' => $transaction->order_number,
                                'total_amount' => $transaction->total_amount,
                                'shipping_cost' => $shipping_cost,
                                'subtotal' => $subtotal,
                                'tax' => $tax,
                                'status' => 'processing',
                                'payment_id' => $paymentId,
                                'payment_status' => 'paid',
                                'order_type' => 'manual',
                                'shipping_address' => json_encode($metadata['shipping_details'] ?? []),
                                'phone' => $transaction->customer_phone ?? '',
                                'email' => $transaction->customer_email ?? ''
                            ]);

                            // Create order items
                            foreach ($cartItems as $item) {
                                OrderItem::create([
                                    'order_id' => $order->id,
                                    'product_id' => $item['product_id'],
                                    'quantity' => $item['quantity'],
                                    'price' => $item['price'],
                                    'size' => $item['size'] ?? null,
                                    'color' => $item['color'] ?? null
                                ]);
                            }

                            Log::info('Order created successfully for verified payment', [
                                'order_id' => $order->id,
                                'order_number' => $order->order_number
                            ]);
                        } else {
                            Log::info('Order already exists for this payment', [
                                'order_id' => $existingOrder->id
                            ]);
                        }
                    }

                    DB::commit();

                    Log::info('Payment verification and update completed successfully', [
                        'payment_id' => $paymentId,
                        'transaction_id' => $transaction->id ?? null
                    ]);

                    return [
                        'status' => 'success',
                        'message' => 'Payment verified and updated successfully',
                        'payment_status' => $payment->status,
                        'amount' => $payment->amount,
                        'currency' => $payment->currency
                    ];

                } catch (Exception $e) {
                    DB::rollback();
                    Log::error('Failed to update payment status in database: ' . $e->getMessage());
                    throw $e;
                }

            } else {
                Log::info('Payment not yet captured', [
                    'payment_id' => $paymentId,
                    'status' => $payment->status
                ]);

                return [
                    'status' => 'pending',
                    'message' => 'Payment not yet captured',
                    'payment_status' => $payment->status
                ];
            }

        } catch (Exception $e) {
            Log::error('Error verifying payment: ' . $e->getMessage(), [
                'payment_id' => $paymentId,
                'trace' => $e->getTraceAsString()
            ]);

            return [
                'status' => 'error',
                'message' => 'Error verifying payment: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Process Razorpay webhook
     * 
     * @param array $payload - Webhook payload
     * @param string $signature - Webhook signature
     * @return array
     */
    public function processWebhook($payload, $signature)
    {
        try {
            Log::info('Processing Razorpay webhook', [
                'event' => $payload['event'] ?? 'unknown'
            ]);

            // Verify webhook signature if webhook secret is configured
            $webhookSecret = config('services.razorpay.webhook_secret');
            if ($webhookSecret) {
                try {
                    $this->razorpay->utility->verifyWebhookSignature(
                        json_encode($payload),
                        $signature,
                        $webhookSecret
                    );
                } catch (Exception $e) {
                    Log::error('Webhook signature verification failed: ' . $e->getMessage());
                    return [
                        'status' => 'error',
                        'message' => 'Webhook signature verification failed'
                    ];
                }
            }

            $event = $payload['event'] ?? '';
            $paymentId = $payload['payload']['payment']['entity']['id'] ?? null;

            if ($event === 'payment.captured' && $paymentId) {
                Log::info('Payment captured webhook received', [
                    'payment_id' => $paymentId
                ]);

                // Verify and update payment
                return $this->verifyAndUpdatePayment($paymentId);
            }

            return [
                'status' => 'success',
                'message' => 'Webhook processed successfully',
                'event' => $event
            ];

        } catch (Exception $e) {
            Log::error('Webhook processing failed: ' . $e->getMessage());
            return [
                'status' => 'error',
                'message' => 'Webhook processing failed: ' . $e->getMessage()
            ];
        }
    }

    /**
     * Get pending payments that need verification
     * 
     * @return \Illuminate\Database\Eloquent\Collection
     */
    public function getPendingPayments()
    {
        return PaymentTransaction::where('status', 'pending')
            ->whereNotNull('razorpay_order_id')
            ->with(['transaction', 'user'])
            ->get();
    }

    /**
     * Bulk verify pending payments
     * 
     * @return array
     */
    public function verifyPendingPayments()
    {
        $pendingPayments = $this->getPendingPayments();
        $results = [];

        foreach ($pendingPayments as $payment) {
            try {
                $result = $this->verifyAndUpdatePayment(
                    $payment->razorpay_payment_id,
                    $payment->razorpay_order_id
                );
                $results[] = [
                    'payment_id' => $payment->razorpay_payment_id,
                    'result' => $result
                ];
            } catch (Exception $e) {
                $results[] = [
                    'payment_id' => $payment->razorpay_payment_id,
                    'result' => [
                        'status' => 'error',
                        'message' => $e->getMessage()
                    ]
                ];
            }
        }

        return $results;
    }
}
