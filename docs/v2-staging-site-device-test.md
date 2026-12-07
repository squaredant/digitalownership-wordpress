# V2 staging: authorize a WordPress site device

This test authorizes a WordPress installation to prepare registration
requests. For the editorial workflow, both account approvals, and public
verification, continue with the [publisher manual](publisher-manual.md).

## Prerequisites

- The staging credit service is running with `V2_DEVICE_SIGNING_ENABLED=true`,
  the deployed Sepolia V2 directory and registry addresses, and the
  `v2_plugin_pipeline_devices` database table.
- The WordPress staging site runs this plugin build.
- The WordPress `wp-config.php` contains:

  ```php
  define('DOVP_CREDIT_SERVICE_URL', 'https://stagingdigitalownership.squaredant.com/api/credit/api/plugin');
  define('DOVP_ACCOUNT_URL', 'https://stagingdigitalownership.squaredant.com/account');
  define('DOVP_VERIFIER_URL', 'https://stagingdigitalownership.squaredant.com/verify-publication');
  ```

- The linked staging DigitalOwnership account has an active V2 `Approval`
  device for the same directory. The account holder can approve in the browser
  or use an active CLI Approval key.

## Test

1. In WordPress, open **Settings → DigitalOwnership Verification** and connect
   the site to the staging account. Use **Check account connection now** after
   completing the account-page link.
2. In **V2 staging: authorize this WordPress installation**, select
   **Create site authorization request**, then download the JSON file.
3. In the linked DigitalOwnership account, unlock the browser Approval device.
   Open **Add a WordPress, CLI, or pipeline device** and upload the request.
   Confirm the proposed Pipeline address and authorize it to download the
   signed JSON. For CLI approval, use the active Approval key with:

   ```bash
   digitalownership device approve-add \
     ./digitalownership-wordpress-pipeline-request.json --account \
     --device-file "$HOME/.digitalownership/approval-device.json" \
     --out ./wordpress-pipeline-approved.json
   ```

   The command checks that the request is for that account and Approval device,
   confirms the site's Pipeline key signed its own addition request, and writes
   the Approval signature. No registration credit is spent.
4. Return `wordpress-pipeline-approved.json` to a WordPress administrator.
   Upload it under **Activate site Pipeline device**.
5. WordPress should show **V2 site Pipeline device active** and its public
   address. The activation submits one Sepolia key-lifecycle transaction but
   spends no registration credit.

## Expected safety checks

- Uploading a result for a different Pipeline address fails.
- An expired authorization request fails; create and approve a fresh request.
- A result signed by an inactive or different Approval device fails.
- Repeating **Create site authorization request** after activation reports the
  same active site address and does not create another device.

## Next: register one approved fixed-content version

Continue with [V2 staging: register WordPress fixed content](v2-staging-fixed-content-test.md).
