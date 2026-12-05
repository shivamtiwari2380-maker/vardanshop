<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; background: #f3f4f6; padding: 24px;">
    <div style="max-width: 520px; margin: 0 auto; background: #ffffff; border-radius: 12px; padding: 24px; border: 1px solid #e5e7eb;">
        @if($status === 'approved')
            <h2 style="color: #0B1F4D; margin-top: 0;">Seller Account Approved!</h2>
            <p style="color: #374151; font-size: 14px; line-height: 1.6;">
                Namaste <strong>{{ $seller->name }}</strong>,<br><br>
                Super Admin ne aapki <strong>{{ $seller->company_name }}</strong> (GST: <strong>{{ $seller->gst_number ?: 'N/A' }}</strong>) seller request accept kar li hai.
            </p>
            <p style="color: #047857; font-size: 14px; font-weight: bold;">
                Ab aap apni Email ID ({{ $seller->email }}) ya Mobile Number ({{ $seller->phone }}) aur Password se login karke apne products upload kar sakte hain!
            </p>
            <p style="margin: 20px 0;">
                <a href="{{ route('login') }}" style="display: inline-block; padding: 12px 22px; background: #0B1F4D; color: #ffffff; text-decoration: none; border-radius: 8px; font-weight: bold; font-size: 14px;">
                    Login to VardanStore Seller Panel
                </a>
            </p>
        @else
            <h2 style="color: #dc2626; margin-top: 0;">Seller Request Not Approved</h2>
            <p style="color: #374151; font-size: 14px; line-height: 1.6;">
                Namaste <strong>{{ $seller->name }}</strong>,<br><br>
                Unfortunately, aapki <strong>{{ $seller->company_name }}</strong> ke liye seller request abhi approve nahi hui hai. Adhik jaankari ke liye VardanStore support se contact karein.
            </p>
        @endif
        <hr style="border: none; border-top: 1px solid #e5e7eb; margin: 16px 0;">
        <p style="color: #6b7280; font-size: 12px; margin: 0;">
            VardanStore Support &bull; {{ config('mail.from.address') }}
        </p>
    </div>
</body>
</html>
