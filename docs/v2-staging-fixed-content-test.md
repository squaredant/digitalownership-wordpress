# V2 staging: register WordPress fixed content

This staging test registers one administrator-approved WordPress fixed-content
file and its evidence manifest through the V2 site Pipeline device and a
separate account Approval device. WordPress publishes only after both
transactions complete.

## Prerequisites

- Complete [authorize a WordPress site device](v2-staging-site-device-test.md).
- The connected account has at least one registration credit.
- For an account that already has V2 device history, either an active browser
  Approval device is available or the existing Approval-device machine can
  authorize this browser once. The CLI is only required for that one-time
  bridge when the existing Approval device is CLI-only.

## Test

1. As the post author, save a draft or private revision and enable the
   DigitalOwnership workflow if needed. For a public revision, select
   **Submit revision to Editor** and optionally propose a public revision note.
   As an Editor or Administrator, choose **Fix submitted revision for review**,
   inspect the exact version, refine the public revision note if needed, then
   submit it for administrator review.
2. As a WordPress Administrator, read the rendered fixed version and its
   SHA-512. Select **Approve and request DigitalOwnership registration**.
   WordPress creates one exact V2 request and holds one registration credit.
3. In **Step 4: Register fixed content**, open the account review to inspect
   the fixed-content preview and SHA-512. Enter the local browser Approval-key
   passphrase and select **Approve registration**. The browser signs the exact
   request locally and sends only the signature for relay.
4. For a new V2 account, this first approval creates an encrypted browser
   Approval key and enrols its public address automatically. For an existing
   CLI-only account, use **Use this browser as a new Approval device for an
   existing account** once: download the request, authorize it with the
   existing Approval device, then upload the approved JSON. Subsequent
   approvals do not use the CLI.
5. Use **Refresh registration and publication status** until WordPress starts
   **Step 5: Register evidence file and publish**. Inspect the evidence-file
   preview and SHA-512, then approve it in the same browser with the same
   local Approval key.
6. Refresh the status until WordPress publishes the post. Verify the public
   version through its verification link; the verifier checks the V2 manifest
   registration and the V2 fixed-content registration independently.

## Expected safety checks

- Uploading an approval JSON for a different fixed file, nonce, deadline,
  account, or Pipeline device fails.
- A request that expires, is declined, or fails can be returned to
  administrator review; a fresh request uses a new nonce and approval window.
- The credit is held while the request is pending and is spent only after the
  confirmed V2 registration transaction. No additional credit is spent for an
  invalid upload.
- The post is not published after the fixed-content registration alone.
  Publication follows only after the evidence-manifest transaction completes.
- A browser Approval key never leaves the browser. The service receives its
  public address and EIP-712 signatures, never its private key or passphrase.
- The same browser Approval key can later authorize a CLI `Pipeline` or
  `Delegated` device from the account page. The CLI host supplies a prepared
  public-key request; the account holder reviews and authorizes it in the
  browser without using the terminal.
- If an Administrator declines a candidate, optional feedback is visible to
  both the Author and Editor. The Author edits the private draft and submits it
  to the Editor again; the old, unregistered candidate can be discarded safely
  from **Older unpublished workflows**.
