<?php

namespace App\Support;

/**
 * English the framework and its packages show people. It is listed here only so that the
 * Translations screen finds it; nothing calls this.
 */
class FrameworkStrings
{
    /** @return array<int, string> */
    public static function all(): array
    {
        return [
            // The password reset email.
            __('Reset Password Notification'),
            __('You are receiving this email because we received a password reset request for your account.'),
            __('Reset Password'),
            __('This password reset link will expire in :count minutes.'),
            __('If you did not request a password reset, no further action is required.'),
            __('Hello!'),
            __('Whoops!'),
            __('Regards,'),
            __("If you're having trouble clicking the \":actionText\" button, copy and paste the URL below\ninto your web browser:"),
            __('All rights reserved.'),
            // Two-step sign-in.
            __('The provided two factor authentication code was invalid.'),
            __('The provided two factor recovery code was invalid.'),
            __('The provided password was incorrect.'),
            // Error pages and answers to the screens.
            __('Unauthorized'),
            __('Payment Required'),
            __('Forbidden'),
            __('Not Found'),
            __('Page Expired'),
            __('Too Many Requests'),
            __('Server Error'),
            __('Service Unavailable'),
            __('Invalid signature.'),
            __('Unauthenticated.'),
            __('CSRF token mismatch.'),
            __('Too Many Attempts.'),
            __('Password confirmation required.'),
            __('This action is unauthorized.'),
        ];
    }
}
