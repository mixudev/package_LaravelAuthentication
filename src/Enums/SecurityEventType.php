<?php

declare(strict_types=1);

namespace Vendor\LaravelAuthentication\Enums;

/**
 * Security audit event taxonomy.
 */
enum SecurityEventType: string
{
    case LOGIN_ATTEMPT               = 'LOGIN_ATTEMPT';
    case LOGIN_SUCCESS               = 'LOGIN_SUCCESS';
    case LOGIN_FAILURE               = 'LOGIN_FAILURE';
    case LOGIN_THROTTLED             = 'LOGIN_THROTTLED';
    case LOGOUT                      = 'LOGOUT';
    case ACCOUNT_LOCKED              = 'ACCOUNT_LOCKED';
    case ACCOUNT_UNLOCKED            = 'ACCOUNT_UNLOCKED';
    case TWO_FACTOR_LOCKED           = 'TWO_FACTOR_LOCKED';
    case TWO_FACTOR_DISABLED        = 'TWO_FACTOR_DISABLED';
    case PASSWORD_CHANGED            = 'PASSWORD_CHANGED';
    case PASSWORD_RESET_REQUESTED    = 'PASSWORD_RESET_REQUESTED';
    case PASSWORD_RESET_COMPLETED    = 'PASSWORD_RESET_COMPLETED';
    case EMAIL_VERIFIED              = 'EMAIL_VERIFIED';
    case SESSION_REVOKED             = 'SESSION_REVOKED';
    case TOKEN_REVOKED               = 'TOKEN_REVOKED';
    case OTP_GENERATED               = 'OTP_GENERATED';
    case OTP_VERIFIED                = 'OTP_VERIFIED';
    case OTP_FAILED                  = 'OTP_FAILED';
    case OTP_BUDGET_EXCEEDED         = 'OTP_BUDGET_EXCEEDED';
    case USER_REGISTERED             = 'USER_REGISTERED';
    case SOCIAL_LOGIN                = 'SOCIAL_LOGIN';
    case SOCIAL_LINK_REJECTED        = 'SOCIAL_LINK_REJECTED';
}
