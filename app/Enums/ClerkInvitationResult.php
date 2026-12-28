<?php

namespace App\Enums;

/**
 * What became of an attempt to invite an account to Clerk.
 */
enum ClerkInvitationResult: string
{
    case Sent = 'sent';
    case HasClerkAccount = 'has_clerk_account';
    case NotNeeded = 'not_needed';
    case NotConfigured = 'not_configured';
}
