<?php

namespace App\Support;

/**
 * Default Refund and Cancellation policy copy. Payment gateways check that
 * these two pages exist on the website — and that they state who may get a
 * refund, how to ask, how long it takes and where the money goes — before
 * turning on a payment method. Admin → Content can edit both; this is only
 * the starting text. The business's contact details (Admin → Content →
 * Contact) are shown under each page.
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
                    This Refund Policy applies to every payment made on Inthes (inthesjobs.com and the Inthes app): job posting plans bought by employers and premium subscriptions bought by job seekers.

                    ## What you pay for
                    All plans on Inthes are digital services. Nothing is shipped or delivered physically. The price (including GST), what the plan includes and how long it lasts are shown before you pay.

                    ## When you get a full refund
                    - Money was debited from your account but the plan or job posting was not activated.
                    - You were charged twice for the same purchase.
                    - Your paid job posting was rejected by our review team and was never published.
                    - The service could not be provided because of a fault on our side.

                    ## When a refund is not given
                    - A job posting that has already been published.
                    - A subscription whose benefits have already been used (for example, job applications sent or a resume downloaded).
                    - A change of mind after the plan has been activated.
                    - Accounts suspended for breaking our Terms of Use.

                    ## How to ask for a refund
                    Email or call us using the contact details below within 7 days of the payment. Share your registered mobile number, the payment date, the amount and the payment / transaction ID. We reply within 2 working days.

                    ## Refund timeline and mode
                    Approved refunds are processed within 5–7 working days of approval and are credited to the same payment method you used (UPI, debit / credit card, net banking or wallet). Your bank may take a further 2–3 working days to show the amount in your account. Refunds are not paid in cash or to any other account.

                    ## Contact
                    For any question about a payment or a refund, contact us using the details below.
                    TEXT,
            ],
            'cancellation' => [
                'title' => 'Cancellation Policy',
                'body' => <<<'TEXT'
                    This Cancellation Policy explains how a plan or a job posting bought on Inthes (inthesjobs.com and the Inthes app) can be cancelled.

                    ## Job seeker subscriptions
                    Every paid plan is a one-time payment for the period shown at checkout. Nothing is charged automatically later, so there is no recurring payment to cancel. You can switch back to the Free plan at any time from My Plan in your profile; the paid benefits then end with the period you already paid for.

                    ## Employer job posting plans
                    You can close a job posting at any time from Manage postings. A job posting plan that has been bought but not yet used to publish a job can be cancelled within 7 days of the payment by emailing or calling us using the contact details below.

                    ## How to cancel
                    Contact us within 7 days of the payment with your registered mobile number, the payment date and the payment / transaction ID. We confirm the cancellation within 2 working days.

                    ## Cancellation charges and refund
                    There is no cancellation charge. When a cancellation is accepted, the full amount is refunded to the original payment method within 5–7 working days, as described in our Refund Policy.

                    ## When a plan cannot be cancelled
                    A plan cannot be cancelled for a refund once a job posting has been published with it, or once a subscription's benefits have been used. You can still stop using it at any time.

                    ## Cancellation by Inthes
                    We may cancel a job posting or an account that breaks our Terms of Use. If a paid job posting is rejected before it is published, the payment is refunded in full.

                    ## Contact
                    To cancel a plan or ask about a cancellation, contact us using the details below.
                    TEXT,
            ],
        ];
    }
}
