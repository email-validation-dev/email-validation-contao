# Email Validation for Contao

A Contao bundle that checks the email addresses people type into your site with
[email-validation.org](https://email-validation.org/): in the forms of the form generator, at registration and in personal
data, and in newsletter subscriptions. A bad address gets one message, and nothing is sent or stored.

The bundle is free (MIT). Checks are a paid service: each uses at most one credit of your account. Without a key it does
nothing.

## What you need

- Contao 5.3 (from 5.3.56), 5.7 (from 5.7.19) or 6 (from 6.0.9) in the Managed Edition, on PHP 8.1 or later (or what your Contao
  needs) with the `curl` extension.
- An [API key](https://email-validation.org/app/api-keys/) with **Validate addresses** and a daily credit cap.

## Install

In your project's folder:

```bash
composer config repositories.email-validation-org vcs https://github.com/email-validation-dev/email-validation-contao
composer require "email-validation/contao-email-validation-org:^1.0"
```

Put the key into `.env.local`, and keep that file out of your repository:

```text
EMAIL_VALIDATION_ORG_API_KEY=your key
```

Add this to `config/config.yaml`, then run `php vendor/bin/contao-console cache:clear`:

```yaml
email_validation_org:
    stop_on_remove: true
```

`stop_on_remove` also refuses known spam traps and complainers. Try a form with `no_mailbox@sandbox.email-validation.org`: it is
refused, at no cost.

All settings, and the order in which to take it out again: https://email-validation.org/docs/guides/contao/

## Good to know

- **Sent to us:** the address, and nothing else.
- **No answer, no harm:** when a check cannot be made, the form goes through, unless you set `fail_closed`.
- **Kept for a day** in your site's cache, under a keyed hash and never as an address.
- **Tested** in Contao 5.3.57, 5.7.20 and 6.0.9 with a stand-in for our API.

Questions: support@email-validation.org
