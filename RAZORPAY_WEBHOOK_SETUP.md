# Razorpay Webhook Setup Guide

This guide explains how to set up Razorpay webhooks to automatically resolve pending payment issues in your e-commerce application.

## Problem

Some users are experiencing issues where:
- Payment is successful in Razorpay
- Payment is received in Razorpay dashboard
- But payment status shows as "pending" in your application
- Orders are not created automatically

## Solution

We've implemented a webhook system that automatically:
1. Receives payment notifications from Razorpay
2. Verifies payment status directly from Razorpay API
3. Updates payment status in your database
4. Creates orders for successful payments

## Setup Instructions

### 1. Configure Razorpay Webhook

1. **Log in to Razorpay Dashboard**
   - Go to [Razorpay Dashboard](https://dashboard.razorpay.com/)
   - Navigate to Settings > Webhooks

2. **Add New Webhook**
   - Click "Add New Webhook"
   - Set the webhook URL to: `https://yourdomain.com/api/razorpay/webhook`
   - Select the following events:
     - `payment.captured`
     - `payment.failed`
     - `order.paid`

3. **Copy Webhook Secret**
   - After creating the webhook, copy the webhook secret
   - You'll need this for signature verification

### 2. Configure Webhook Secret

1. **Add to Environment Variables**
   - Open your `.env` file
   - Add the webhook secret:
   ```
   RAZORPAY_WEBHOOK_SECRET=your_webhook_secret_here
   ```

2. **Update Config File**
   - Open `config/services.php`
   - Add the webhook secret to the razorpay configuration:
   ```php
   'razorpay' => [
       'key' => env('RAZORPAY_KEY'),
       'secret' => env('RAZORPAY_SECRET'),
       'webhook_secret' => env('RAZORPAY_WEBHOOK_SECRET'),
   ],
   ```

### 3. Test the Webhook

1. **Test with a Real Payment**
   - Make a test payment through your application
   - Check the logs in `storage/logs/laravel.log`
   - Look for webhook processing messages

2. **Check Payment Status**
   - Verify that payment status is updated to "completed"
   - Confirm that order is created automatically

## Manual Payment Verification

### Using Command Line

1. **List Pending Payments**
   ```bash
   php artisan payments:verify-pending
   ```

2. **Verify Specific Payment**
   ```bash
   php artisan payments:verify-pending --payment-id=pay_29QQoUBi66xm2f
   ```

3. **Verify All Pending Payments**
   ```bash
   php artisan payments:verify-pending --bulk
   ```

### Using API Endpoints

1. **Get Pending Payments**
   ```
   GET /api/razorpay/pending-payments
   ```

2. **Verify Specific Payment**
   ```
   POST /api/razorpay/verify-payment-direct
   Body: {
     "payment_id": "pay_29QQoUBi66xm2f",
     "order_id": "order_xxxxx" // optional
   }
   ```

3. **Bulk Verify Payments**
   ```
   POST /api/razorpay/verify-pending-payments
   ```

## How It Works

### Webhook Processing

1. **Razorpay sends webhook** when payment status changes
2. **System receives webhook** at `/api/razorpay/webhook`
3. **Signature verification** ensures webhook authenticity
4. **Payment verification** checks status with Razorpay API
5. **Database update** marks payment as completed
6. **Order creation** creates order if it doesn't exist

### Direct Verification

1. **Fetch payment details** from Razorpay API
2. **Check payment status** (captured, pending, failed)
3. **Update local database** with payment status
4. **Create order** if payment is successful and order doesn't exist

## Troubleshooting

### Webhook Not Working

1. **Check Webhook URL**
   - Ensure the webhook URL is accessible
   - Verify the URL is correct in Razorpay dashboard

2. **Check Webhook Secret**
   - Verify webhook secret is correctly configured
   - Check if webhook secret matches in Razorpay dashboard

3. **Check Logs**
   - Look for webhook processing errors in `storage/logs/laravel.log`
   - Check for signature verification failures

### Payment Still Pending

1. **Check Razorpay Dashboard**
   - Verify payment is actually captured in Razorpay
   - Check payment status in Razorpay dashboard

2. **Manual Verification**
   - Use the command line tool to verify payment manually
   - Check if payment transaction exists in database

3. **Check Database**
   - Verify payment transaction record exists
   - Check if transaction has correct payment status

### Order Not Created

1. **Check Payment Status**
   - Ensure payment is marked as "completed"
   - Verify transaction payment status is "Paid"

2. **Check Metadata**
   - Ensure payment transaction has valid metadata
   - Check if cart items are present in metadata

3. **Check Logs**
   - Look for order creation errors in logs
   - Verify all required fields are present

## Monitoring

### Log Messages to Watch

- `Processing Razorpay webhook` - Webhook received
- `Payment captured webhook received` - Payment captured
- `Payment is captured, updating database` - Updating payment status
- `Order created successfully for verified payment` - Order created
- `Payment verification and update completed successfully` - Verification complete

### Common Error Messages

- `Webhook signature verification failed` - Invalid webhook signature
- `Payment transaction not found in database` - Payment not in database
- `Payment not yet captured` - Payment still pending
- `Failed to update payment status in database` - Database update failed

## Security Considerations

1. **Webhook Signature Verification**
   - All webhooks are verified using Razorpay signature
   - Invalid signatures are rejected

2. **API Authentication**
   - All API endpoints require authentication
   - Webhook endpoint is public but signature-verified

3. **Data Validation**
   - All input data is validated
   - SQL injection protection through Eloquent ORM

## Support

If you encounter issues:

1. **Check the logs** in `storage/logs/laravel.log`
2. **Verify Razorpay dashboard** for payment status
3. **Test with command line tool** for manual verification
4. **Contact support** with specific error messages and payment IDs

## Future Enhancements

1. **Email Notifications**
   - Notify admins of payment verification results
   - Customer notifications for payment status changes

2. **Retry Mechanism**
   - Automatic retry for failed verifications
   - Configurable retry intervals

3. **Analytics Dashboard**
   - Payment verification success rates
   - Time-based verification metrics 