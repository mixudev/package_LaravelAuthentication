<?php

declare(strict_types=1);

/*
|=============================================================================
| LANGUAGE FILE: ENGLISH
| Package: mixudev/laravel-authentication
| Description: All authentication system messages in English.
|=============================================================================
*/

return [
    'verify_email_title' => 'Verify your email address',
    'verify_email_subtitle' => 'Check your inbox for a verification link.',
    'verify_email_resend' => 'Resend verification email',

    /*
    |--------------------------------------------------------------------------
    | Authentication Error Messages
    |--------------------------------------------------------------------------
    */
    'auth_failed'             => 'These credentials do not match our records.',
    'invalid_credentials'     => 'These credentials do not match our records.',
    'invalid_password'        => 'The provided password was incorrect.',
    'throttled'               => 'Too many login attempts. Please try again in :seconds seconds.',
    'throttle_error'          => 'Too many attempts. Please try again in :seconds seconds.',
    'throttle_error_unknown'  => 'Too many attempts. Please try again later.',
    'account_locked'          => 'Your account is temporarily locked for security reasons.',
    'logged_out'              => 'You have been logged out successfully.',
    'password_history'        => 'You cannot reuse any of your last :count passwords.',
    'password_not_found'      => 'Passkey not found.',
    'captcha_failed'          => 'CAPTCHA verification failed or expired. Please try again.',

    /*
    |--------------------------------------------------------------------------
    | 2FA & Session Messages
    |--------------------------------------------------------------------------
    */
    'invalid_two_factor_code' => 'The two-factor authentication or recovery code is invalid.',
    'two_factor_required'     => 'Two-factor authentication code required.',
    'two_factor_enabled'      => 'Two-factor authentication (2FA) has been enabled.',
    'two_factor_disabled'     => 'Two-factor authentication (2FA) has been disabled.',
    'session_revoked'         => 'The session was successfully revoked.',
    'other_sessions_revoked'  => 'All other active sessions have been logged out.',

    /*
    |--------------------------------------------------------------------------
    | OTP Messages
    |--------------------------------------------------------------------------
    */
    'otp_sent'                => 'A verification code has been sent to your email.',
    'otp_expired'             => 'The OTP code has expired. Please request a new one.',
    'otp_resent'              => 'A new verification code has been resent.',
    'mail_otp_title'          => 'Login Verification Code',
    'mail_otp_greeting'       => 'Hello',
    'mail_otp_body'           => 'Use the following verification code to sign in to your account:',
    'mail_otp_expiry'         => 'This code is valid for :minutes minutes. For your security, do not share this code with anyone.',
    'mail_otp_ignore'         => 'If you did not request this code, you can ignore this email.',
    'mail_new_device_title'   => 'New Device Login Detected',
    'mail_new_device_greeting' => 'Hello',
    'mail_new_device_body'    => 'We detected a login to your account from a new device or location:',
    'mail_device_browser'     => 'Device & Browser:',
    'mail_device_ip'          => 'IP Address:',
    'mail_device_location'    => 'Approximate Location:',
    'mail_device_time'        => 'Time:',
    'mail_new_device_safe'    => 'If this was you, you can ignore this email. If you did not perform this activity, secure your account immediately:',
    'mail_secure_account'     => 'Secure Account & Revoke Session',
    'mail_new_device_footer'  => 'This email was sent automatically to help protect your account.',

    /*
    |--------------------------------------------------------------------------
    | Password Reset Messages
    |--------------------------------------------------------------------------
    */
    'password_reset_link_sent' => 'If an account with that email exists, a password reset link has been sent. Please check your inbox.',
    'auth_throttled_later' => 'Too many login attempts. Please try again later.',
    'email_verification_forbidden' => 'This verification link does not belong to your account.',
    'email_verification_invalid' => 'Invalid email verification link. The hash does not match your current email address.',
    /*
    |--------------------------------------------------------------------------
    | Attribute Labels
    |--------------------------------------------------------------------------
    */
    'attribute_name' => 'name',
    'attribute_email' => 'email',
    'attribute_password' => 'password',
    'attribute_password_confirmation' => 'password confirmation',
    'attribute_new_password' => 'new password',
    'attribute_otp' => 'verification code',
    'attribute_identifier' => 'email or username',
    'authenticated' => 'Signed in successfully.',
    'account_locked_support' => 'Your account is temporarily locked. Please contact support.',
    'confirm_password_required' => 'Please confirm your password.',
    'password_confirmed' => 'Password confirmed successfully.',
    'unauthenticated' => 'Unauthenticated.',
    'email_already_verified' => 'Your email address is already verified.',
    'email_verified' => 'Your email address has been verified.',
    'verification_link_sent' => 'A new verification link has been sent to your email.',
    'otp_disabled' => 'One-time password authentication is currently disabled.',
    'otp_sent_generic' => 'If an account exists for that identifier, a verification code has been sent.',
    'otp_send_failed' => 'We are unable to send a verification code right now. Please try again later.',
    'otp_invalid' => 'The verification code is incorrect or has expired.',
    'otp_verified' => 'Verification successful.',
    'otp_verify_failed' => 'We are unable to verify the code right now. Please request a new code and try again.',
    'passkey_throttled' => 'Too many passkey requests. Please try again later.',
    'password_reset_disabled' => 'Password recovery is currently disabled.',
    'password_reset_generic' => 'If an account exists for that email, a password reset link has been sent.',
    'registration_failed' => 'We are unable to create your account right now. Please try again later.',
    'two_factor_challenge_required' => 'Two-factor authentication is required to continue.',
    'two_factor_session_invalid' => 'Your two-factor session is invalid or has expired. Please sign in again.',
    'two_factor_success' => 'Two-factor authentication completed successfully.',
    'two_factor_already_enabled' => 'Two-factor authentication is already enabled on your account.',
    'social_provider_disabled' => 'Social sign-in with :provider is disabled or unsupported.',
    'social_auth_success' => 'Signed in successfully with :provider.',
    'social_auth_failed' => 'Sign-in with :provider failed. Please try again.',
    'password_reset_sent'     => 'A password reset link has been sent to your email.',
    'password_reset_done'     => 'Your password has been updated successfully. Please log in again.',
    'password_reset_invalid'  => 'This password reset link is invalid or has expired.',

    /*
    |--------------------------------------------------------------------------
    | Registration Messages
    |--------------------------------------------------------------------------
    */
    'registered'              => 'Account created successfully. Please log in.',
    'registration_disabled'   => 'Registration is currently disabled.',
    'email_taken'             => 'This email address is already in use.',
    'username_taken'          => 'This username is already taken.',

    /*
    |--------------------------------------------------------------------------
    | UI Labels
    |--------------------------------------------------------------------------
    */
    'sign_in'                 => 'Sign In to Your Account',
    'sign_in_subtitle'        => 'Please enter your credentials to continue.',
    'sign_in_btn'             => 'Sign In',
    'sign_in_otp'             => 'Sign in without password using OTP Code',
    'no_account'              => 'Don\'t have an account?',
    'register_now'            => 'Register now',
    'forgot_password'         => 'Forgot password?',
    'remember_me'             => 'Remember me',
    'identifier_label'        => 'Email or Username',
    'identifier_placeholder'  => 'name@domain.com or username',
    'password_label'          => 'Password',
    'password_placeholder'    => 'Enter your password',

    'register_title'          => 'Create New Account',
    'register_subtitle'       => 'Fill in the information below to register your account.',
    'register_btn'            => 'Create Account',
    'already_account'         => 'Already have an account?',
    'login_here'              => 'Sign in here',
    'terms_agree'             => 'I agree to the',
    'terms_label'             => 'Terms & Conditions',

    'otp_request_title'       => 'Passwordless Sign In',
    'otp_request_subtitle'    => 'Enter your email to receive a one-time verification code.',
    'otp_request_btn'         => 'Send Verification Code',
    'back_to_login'           => 'Sign in with password instead',
    'back_to_login_arrow'     => 'Back to login',

    'otp_verify_title'        => 'Verify Your Code',
    'otp_verify_subtitle'     => 'Enter the 6-digit security code sent to your email.',
    'otp_verify_btn'          => 'Verify & Sign In',
    'otp_resend_hint'         => 'Didn\'t receive a code?',
    'otp_resend_btn'          => 'Resend',
    'remember_device'         => 'Remember me on this device',

    'two_factor_title'        => 'Two-Factor Authentication',
    'two_factor_subtitle'     => 'Open your Authenticator app (Google Auth/Authy) and enter the 6-digit code.',
    'two_factor_btn'          => 'Verify & Proceed',
    'two_factor_use_recovery' => 'Use a Recovery Backup Code',
    'two_factor_use_totp'     => 'Use Authenticator App Code',
    'trust_device_label'      => 'Trust this device for 30 days',

    'confirm_password_title'    => 'Confirm Password',
    'confirm_password_subtitle' => 'This is a secure area. Please confirm your password before continuing.',
    'confirm_password_btn'      => 'Confirm Password',

    'sessions_title'          => 'Active Sessions & Devices',
    'sessions_subtitle'       => 'Manage and revoke active login sessions on your devices.',
    'current_session'         => 'Current Device',
    'last_active'             => 'Last Active',
    'revoke_btn'              => 'Revoke Access',
    'revoke_others_btn'       => 'Log Out All Other Devices',

    'forgot_title'            => 'Password Recovery',
    'forgot_subtitle'         => 'Enter your registered email and we\'ll send you a reset link.',
    'forgot_btn'              => 'Send Reset Link',

    'reset_title'             => 'Reset Your Password',
    'reset_subtitle'          => 'Please enter a new password for your account.',
    'reset_btn'               => 'Save New Password',
    'full_name'               => 'Full Name',
    'full_name_placeholder'   => 'Your full name',
    'email_label'             => 'Email Address',
    'email_placeholder'       => 'name@domain.com',
    'confirm_password_label'  => 'Confirm Password',
    'confirm_password_placeholder' => 'Repeat password',
    'new_password_label'      => 'New Password',
    'new_password_placeholder' => 'Enter your new password',

    'passkey_sign_in'         => 'Sign In with Passkey',
    'passkey_btn'             => 'Sign in with Passkey / Face ID',
    'passkey_register_btn'    => 'Register New Passkey',
    'passkey_title'           => 'Passkeys (FIDO2 / WebAuthn)',
    'passkey_subtitle'        => 'Log in securely without passwords using Touch ID, Face ID, or Security Keys.',
    'passkey_name'            => 'Passkey Device Name',
    'passkey_registered'      => 'Passkey registered successfully.',
    'passkey_deleted'         => 'Passkey deleted successfully.',
    'passkey_failed'          => 'Passkey authentication failed or cancelled.',
    'passkey_registration_failed' => 'Unable to register this passkey. Please try again or use a different authenticator.',
    'passkey_not_supported'   => 'Passkeys are not supported on this browser or device.',
    'passkey_none_registered' => 'No passkeys found for this account. Please log in with your password.',
    'processing'              => 'Processing...',
    'disable_2fa_password_placeholder' => 'Current password',
    'setup_totp_placeholder'  => 'Example: 123456',
    'two_factor_setup_subtitle' => 'Scan the QR code below using an authenticator app like Google Authenticator, Authy, or 1Password on your phone.',

    /*
    |--------------------------------------------------------------------------
    | Form Input Validation Messages
    |--------------------------------------------------------------------------
    */
    'validation_required'     => 'The :attribute field is required.',
    'validation_email'        => 'The :attribute must be a valid email address.',
    'validation_min'          => 'The :attribute must be at least :min characters.',
    'validation_max'          => 'The :attribute may not be greater than :max characters.',
    'validation_confirmed'    => 'The :attribute confirmation does not match.',
    'validation_string'       => 'The :attribute must be a string.',
    'validation_unique'       => 'The :attribute has already been taken.',
    'validation_numeric'      => 'The :attribute must be a number.',
    'validation_digits'       => 'The :attribute must be :digits digits.',

    /*
    |--------------------------------------------------------------------------
    | Password Rule Validation Messages
    |--------------------------------------------------------------------------
    */
    'password_must_be_string'    => 'The :attribute must be a string.',
    'password_min_length'        => 'The :attribute must be at least :min characters long.',
    'password_require_uppercase' => 'The :attribute must contain at least one uppercase letter.',
    'password_require_lowercase' => 'The :attribute must contain at least one lowercase letter.',
    'password_require_number'    => 'The :attribute must contain at least one number.',
    'password_require_symbol'    => 'The :attribute must contain at least one special character (:charset).',

    /*
    |--------------------------------------------------------------------------
    | Login Identifier Rule Validation Messages
    |--------------------------------------------------------------------------
    */
    'identifier_must_be_string'  => 'The :attribute must be a valid string.',
    'identifier_length'          => 'The :attribute must be between 3 and 255 characters.',
    'identifier_invalid_chars'   => 'The :attribute contains invalid characters.',

    /*
    |--------------------------------------------------------------------------
    | Security Policy Rule Validation Messages
    |--------------------------------------------------------------------------
    */
    'security_null_byte'         => 'The :attribute contains forbidden null byte characters.',

    /*
    |--------------------------------------------------------------------------
    | Countdown / Retry countdown strings
    |--------------------------------------------------------------------------
    */
    'retry_wait'             => 'Too many attempts. Please try again in',
    'retry_wait_finished'    => 'Wait time is over. You can try again.',
    'retry_minutes'          => ':minutes minutes',
    'retry_minutes_seconds'  => ':minutes minutes :seconds seconds',
    'retry_seconds_only'     => ':seconds seconds',

    'divider'                 => 'OR',
    'otp_disabled_runtime' => 'OTP authentication is currently disabled.',
    'otp_recently_requested' => 'An OTP was recently requested. Please wait before requesting another.',
    'otp_expired_or_invalid' => 'The OTP code has expired or is invalid.',
    'otp_too_many_attempts' => 'Too many invalid attempts. Please request a new OTP code.',
    'otp_incorrect' => 'The provided OTP code is incorrect.',
    'passkey_challenge_used' => 'Passkey registration challenge expired or already used. Please retry.',
    'passkey_challenge_expired' => 'Passkey registration challenge expired. Please retry.',
    'passkey_credential_missing' => 'Missing WebAuthn credential ID.',
    'passkey_payload_invalid' => 'WebAuthn registration payload missing public key or attestation object.',
    'passkey_challenge_missing' => 'Missing challenge in WebAuthn clientDataJSON.',
    'passkey_assertion_invalid' => 'Passkey challenge expired or invalid.',
    'passkey_clone_detected' => 'WebAuthn cloned authenticator detected: invalid sign counter.',
    'password_must_differ' => 'The new password must differ from the current password.',
    'auth_disabled_runtime' => 'Authentication service is currently disabled.',
    'auth_too_many_attempts' => 'Too many login attempts.',
    'strategy_unsupported' => 'The requested authentication strategy is not supported.',
    'registration_disabled_runtime' => 'Registration is currently disabled.',
    'otp_account_missing' => 'OTP verified but no account found for the given identifier.',
    'account_locked_runtime' => 'Account is temporarily locked.',
    'password_reset_token_invalid' => 'Invalid or expired password reset token.',
    'passkey_payload_incomplete' => 'Invalid or incomplete passkey assertion payload.',
    'passkey_ceremony_invalid' => 'Invalid passkey assertion ceremony type.',
    'account_security_title' => 'Account Security Center',
    'verified' => 'Verified',
    'logout' => 'Log Out',
    'two_factor_not_enabled' => 'Not Enabled',
    'two_factor_protected' => 'Your account is protected with a 6-digit security code from your authenticator app.',
    'two_factor_add_protection' => 'Add an extra layer of security to your account using an authenticator app on your phone.',
    'two_factor_disable' => 'Disable Two-Factor Authentication (2FA)',
    'two_factor_disable_confirm_title' => 'Confirm Disable 2FA',
    'two_factor_disable_confirm_text' => 'Enter your account password to confirm disabling two-factor authentication.',
    'cancel' => 'Cancel',
    'two_factor_enable' => 'Enable 2FA Now',
    'passkey_device_title' => 'Passkeys (FIDO2 / WebAuthn)',
    'passkey_device_description' => 'Sign in quickly without a password using Touch ID, Face ID, or a FIDO2 security key.',
    'registered_devices' => 'Registered Devices',
    'last_used' => 'Last used:',
    'never_used' => 'Never used',
    'delete' => 'Delete',
    'security_health' => 'Account Security Health',
    'total_active_sessions' => 'Total Active Sessions',
    'two_factor_status' => '2FA TOTP Status',
    'registered_passkeys' => 'Registered Passkeys',
    'other_devices' => 'Other Devices',
    'recent_login_history' => 'Recent Login History',
    'recent_activities' => 'last 5 activities',
    'method' => 'Method',
    'login_time' => 'Login Time',
    'manual_secret_key' => 'Manual Secret Key',
    'save_recovery_codes' => 'Save Recovery Codes',
    'recovery_codes_description' => 'Store these codes safely. Use them if you lose access to your phone or authenticator app. Each code can be used only once.',
    'setup_qr_instruction' => 'Open your authenticator app, tap (+), then choose Scan a QR code.',
    'manual_key_toggle' => 'Unable to scan? Use manual key',
    'manual_key_close' => 'Close manual key',
    'setup_code_label' => 'Enter the :digits-digit code from the app to confirm',
    'passkey_delete_confirm' => 'Delete this passkey?',
    'passkey_default_name' => 'My Device',
    'two_factor_code_label' => ':digits-Digit Security Code',
    'recovery_code_label' => 'Backup Recovery Code',
    'mail_verify_email_subject' => 'Verify Your Email Address',
    'mail_verify_email_title' => 'Confirm Your Email Address',
    'mail_verify_email_greeting' => 'Hello',
    'mail_verify_email_body' => 'Please click the button below to verify your email address and activate your account:',
    'mail_verify_email_action' => 'Verify Email Address',
    'mail_verify_email_expiry' => 'This verification link will expire in :minutes minutes.',
    'mail_verify_email_ignore' => 'If you did not create an account, you can safely ignore this email.',
    'social_link_confirmation_required' => 'Additional confirmation is required to link your :provider account.',
    'social_link_email_subject' => 'Confirm Social Account Link',
    'social_link_email_title' => 'Confirm Linking :provider Account',
    'social_link_email_body' => 'A sign-in attempt via :provider matched your email address. If this was you, click below to link :provider to your account.',
    'social_link_email_action' => 'Confirm Account Link',
    'social_link_email_ignore' => 'If you did not initiate this request, ignore this email and consider changing your password.',
    'social_link_confirmed' => 'Your :provider account has been linked. You may now sign in.',
    'social_link_invalid' => 'The social link confirmation token is invalid or has expired.',
    'otp_budget_exceeded' => 'OTP email send budget exceeded.',
];
