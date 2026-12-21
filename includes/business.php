<?php
/**
 * Registered legal name behind the Aalaya brand.
 *
 * Shown on the login page, policies, sign-up and payment pages because the
 * payment gateway (Cashfree) checks for it. It must match the name on the
 * Cashfree account exactly; change it here only.
 */
const BUSINESS_LEGAL_NAME = 'Punith Kumar';

function businessLegalLine(): string
{
    return 'Aalaya is owned and operated by ' . htmlspecialchars(BUSINESS_LEGAL_NAME, ENT_QUOTES, 'UTF-8') . '.';
}
