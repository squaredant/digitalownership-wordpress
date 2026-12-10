# Publisher guide

Start with the [installation and publication walkthrough](../README.md).
A WordPress Administrator connects the site and reviews submitted versions.
The DigitalOwnership account holder approves the two registrations.

## Revise a published article

1. In WordPress, start a private revision, edit and save it, then hand it to
   an Editor. The current verified version remains public during review.
2. Use internal notes for editorial feedback. Enter a public revision note
   when you want readers to see what changed.
3. The Editor fixes the saved revision and submits it to an Administrator.
   After administrator approval, the account holder approves both registration
   requests. Refresh the publication status to confirm the replacement is live.

If an Administrator declines the candidate, use the feedback to revise the
private draft and submit it again.

## Withdraw a verified publication

A WordPress Administrator can withdraw public verification from the
DigitalOwnership panel before making the post private or moving it to the
trash. Withdrawal ends public access to the evidence served by WordPress.
Earlier blockchain registrations remain part of the public chain record.

## Check what readers see

Open the post in a signed-out browser and follow **Verify this version**.
Successful verification confirms the fixed content matches its fingerprint
and that the fixed content and evidence manifest were registered.

## Get help

If WordPress is waiting on account approval, open the review link for the
exact version shown in the editor. After approving, return to WordPress and
refresh the publication status. If the site connection or approval still
fails, contact [DigitalOwnership support](https://digitalownership.squaredant.com/support).

Review the [Terms](https://digitalownership.squaredant.com/terms) and
[Privacy Notice](https://digitalownership.squaredant.com/privacy) before
publishing. The public evidence manifest includes the organisation’s
publishing email.

## Style the evidence panel

To add space between the article, evidence panel, and footer, add this rule
in your theme's **Additional CSS** settings:

```css
.dovp-verification {
  margin-top: 2.5rem;
  padding-top: 1.25rem;
  border-top: 1px solid #d0d0d0;
  margin-bottom: 2rem;
}
```

This affects all DigitalOwnership evidence panels on the site. The
registered article and manifest keep their original bytes.
