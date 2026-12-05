<!DOCTYPE html>
<html>
<body style="font-family: Arial, sans-serif; background: #f3f4f6; padding: 24px;">
    <div style="max-width: 480px; margin: 0 auto; background: #ffffff; border-radius: 12px; padding: 24px; border: 1px solid #e5e7eb;">
        <h2 style="color: #0B1F4D; margin-top: 0;">VardanStore Security OTP</h2>
        <p style="color: #374151; font-size: 14px;">Hello {{ $userName }},</p>
        <p style="color: #374151; font-size: 14px;">
            {{ $purpose === 'reset_password'
                ? 'Use the OTP below to reset your VardanStore password:'
                : 'Use the OTP below to verify your VardanStore registration:' }}
        </p>
        <div style="background: #f0f9ff; border: 1px dashed #0284c7; padding: 16px; text-align: center; border-radius: 8px; margin: 18px 0;">
            <span style="font-size: 28px; font-weight: bold; letter-spacing: 6px; color: #0B1F4D;">{{ $otp }}</span>
        </div>
        <p style="color: #dc2626; font-size: 13px; font-weight: bold;">This OTP is valid for 3 minutes only.</p>
        <p style="color: #6b7280; font-size: 12px;">If you did not request this, please ignore this email.</p>
    </div>
</body>
</html>
