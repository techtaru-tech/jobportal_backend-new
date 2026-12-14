<?php

namespace App\Support;

/**
 * Default Refund and Cancellation policy copy. Payment gateways check that
 * these two pages exist on the website before turning on a payment method.
 * Admin → Content can edit both; this is only the starting text, used by
 * the migration that adds them and by ContentSeeder.
 */
final class PolicyPages
{
    /** @return array<string, array{title: string, body: string}> */
    public static function all(): array
    {
        return [
            'refund' => [
                'title' => 'Refund Policy',
                'body' => <<<'TEXT'
                    This Refund Policy applies to every payment made on Inthes — job posting plans bought by employers and premium subscriptions bought by job seekers, on the website or in the app.

                    ## What you pay for
                    All plans on Inthes are digital services. The price, what the plan includes and how long it lasts are shown before you pay. Prices include GST.

                    ## When you get a full refund
                    - Money was taken from your account but the plan or job posting was not activated.
                    - You were charged twice for the same purchase.
                    - Your paid job posting was rejected by our review team and was never published.
                    - Our service could not deliver what the plan promised because of a fault on our side.

                    ## When a refund is not given
                    - A job posting that has already been published on the site.
                    - A subscription after its benefits have been used (for example, applications made or resume downloaded).
                    - A change of mind after the plan has been activated.
                    - Accounts suspended for breaking our Terms of Use.

                    ## How to ask for a refund
                    Write to us from the Contact Us page within 7 days of the payment, with your registered phone number, the payment date and the amount. We reply within 2 working days.

                    ## How the refund is paid
                    Approved refunds go back to the same method you paid with (UPI, card, net banking or wallet). Once we approve it, the money usually reaches your account in 5–7 working days, depending on your bank.

                    ## Contact
                    Questions about a payment? Reach us from the Contact Us page.
                    TEXT,
            ],
            'cancellation' => [
                'title' => 'Cancellation Policy',
                'body' => <<<'TEXT'
                    This Cancellation Policy explains how to cancel a plan or a job posting on Inthes.

                    ## Job seeker subscriptions
                    Every paid plan is a one-time payment for the period shown at checkout. Nothing is charged automatically later, so there is no recurring payment to cancel. You can switch back to the Free plan at any time from My Plan in your profile; the paid benefits then end with the period you already paid for.

                    ## Employer job posting plans
                    You can close a job posting at any time from Manage postings. A job posting plan that has been bought but not yet used to publish a job can be cancelled by writing to us from the Contact Us page within 7 days of the payment; it is then refunded as described in our Refund Policy.

                    ## Cancellation after use
                    A plan cannot be cancelled for a refund once a job posting has been published with it, or once a subscription's benefits have been used. You can still stop using it at any time.

                    ## Cancellation by Inthes
                    We may cancel a job posting or an account that breaks our Terms of Use. If a paid job posting is rejected before it is published, the payment is refunded in full.

                    ## Contact
                    To cancel a plan or ask about a cancellation, reach us from the Contact Us page.
                    TEXT,
            ],
        ];
    }
}
