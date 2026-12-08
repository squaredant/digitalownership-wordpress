# DigitalOwnership Publication Verification for WordPress

Publish a fixed, verifiable version of a WordPress post or page. Readers can
follow a link on the article to check its evidence.

## 1. Install and connect

1. Complete DigitalOwnership business onboarding and activate your organisation’s
   **Approval device**. Keep its encrypted backup and passphrase separately.
2. In WordPress, go to **Plugins → Add New** and search for
   **DigitalOwnership Publication Verification**. Install and activate it.
3. Go to **Settings → DigitalOwnership Verification** and select **Connect
   DigitalOwnership account**. Approve the connection in the new tab. Return
   to WordPress and select **Check account connection now**.
4. Create and download the site authorization request in WordPress. In your
   DigitalOwnership account, unlock the Approval device and open **Add a
   WordPress, CLI, or pipeline device**. Upload the request, check the site
   device address, authorize it, and download the signed JSON.
5. Back in WordPress, upload the signed file and select **Activate site
   Pipeline device**. Confirm the site is authorized before creating a
   publication review.

Use a publishing email your organisation is comfortable making public.
That email appears in the evidence manifest so readers can independently
verify registrations.

## 2. Publish a verified version

| Who | What to do |
| --- | --- |
| Author | Write and save the draft. Enable the DigitalOwnership publication workflow in the post editor and hand the draft to an Editor. |
| Editor | Review and save the text, fix the saved version, and submit it for administrator review. |
| Administrator | Read the fixed preview and approve it for registration. |
| DigitalOwnership account holder | Review and approve the fixed-content file. Then review and approve the evidence manifest. |
| Administrator | Refresh the publication status in WordPress and confirm the post is public. |

The fixed-content file preserves the approved version. The evidence manifest
links that version to its registration. A new publication normally uses one
registration for each file.

## 3. Verify the published post

Open the public post and select **Verify this version**. The verifier checks
both registrations and compares the fixed content with its recorded fingerprint.

See the [publisher guide](docs/publisher-manual.md) for revisions and withdrawal.
Read the [plugin listing](https://wordpress.org/plugins/digitalownership-publication-verification/)
or [request business onboarding](https://digitalownership.squaredant.com/).
