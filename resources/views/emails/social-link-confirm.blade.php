<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1.0">
  <title>{{ __('authentication::messages.social_link_email_title', ['provider' => $providerLabel]) }}</title>
</head>
<body style="margin:0;padding:0;background-color:#F8FAFC;font-family:-apple-system,BlinkMacSystemFont,'Segoe UI',Roboto,Helvetica,Arial,sans-serif;color:#334155;">
<div style="width:100%;background-color:#F8FAFC;padding:48px 16px;">
  <div style="max-width:460px;margin:0 auto;background-color:#FFFFFF;border:1px solid #E2E8F0;border-radius:12px;padding:36px 32px;">
    <div style="font-size:15px;font-weight:700;color:#0F172A;margin:0 0 24px;">{{ $appName }}</div>
    <p style="font-size:15px;line-height:1.6;color:#1E293B;margin:0 0 12px;">
      {{ __('authentication::messages.mail_verify_email_greeting') }} @if(isset($user) && !empty($user->name))<strong>{{ $user->name }}</strong>,@else,@endif
    </p>
    <p style="font-size:14px;line-height:1.6;color:#475569;margin:0 0 24px;">
      {{ __('authentication::messages.social_link_email_body', ['provider' => $providerLabel]) }}
    </p>
    <div style="text-align:center;margin:0 0 24px;">
      <a href="{{ $confirmationUrl }}" style="display:inline-block;background-color:#0F172A;color:#FFFFFF;text-decoration:none;font-size:14px;font-weight:600;padding:12px 24px;border-radius:8px;">
        {{ __('authentication::messages.social_link_email_action') }}
      </a>
    </div>
    <p style="font-size:12.5px;line-height:1.5;color:#64748B;margin:0 0 24px;">
      {{ __('authentication::messages.mail_verify_email_expiry', ['minutes' => $expiryMinutes]) }}
    </p>
    <div style="border-top:1px solid #F1F5F9;margin:24px 0 20px;"></div>
    <p style="font-size:12px;color:#94A3B8;line-height:1.5;margin:0;">
      {{ __('authentication::messages.social_link_email_ignore') }}<br>
      © {{ date('Y') }} {{ $appName }}.
    </p>
  </div>
</div>
</body>
</html>
