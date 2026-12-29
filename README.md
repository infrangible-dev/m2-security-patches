# Infrangible Security Patches

Checks every hour whether the shop lacks security patches of Adobe or uses packages with known security holes, and
notifies the admin.

Since July 2026 Adobe publishes the monthly security fixes of Magento as patch files, which do not change the version
number. A shop with the newest version can therefore lack every one of them. This module compares the patches with the
files of the shop, so it does not matter how they were installed: with Composer, with Git, while building a container or
by hand.

## What it checks

- **Patches of Adobe**: the monthly security patches and the hotfixes of
  [Adobe's public list](https://repo.magento.com/patch/patch-registry.json) for the installed versions. Each patch is
  installed, missing, only partly installed (with the files without it) or unknown, if files were changed in the same
  place.
- **Security release**: whether there is a newer one of the installed version, for example 2.4.8-p5 for 2.4.8-p3. The
  monthly patches only fit the newest one.
- **Packages of Adobe**: security holes that Adobe fixes with new versions of single packages. They are not in Adobe's
  list, so they are maintained in the file `src/etc/advisories.json` of this module. Shops read its newest version from
  GitHub, without an update of the module.
- **Other packages**: the security holes that [packagist.org](https://packagist.org) knows for the packages that were
  installed from there, the same as of `composer audit`.

For each security hole of a package, the module also finds out whether there is a solution:

- **Update available**: the first version without the hole that the shop allows.
- **Update blocked**: there is a version without the hole, but another package, the `composer.json` of the shop or the
  version of PHP does not allow it. The report names them, for example a Magento version that requires an old package.
- **No update**: there is no version without the hole yet.

The files of the shop are only read, and nothing is installed or changed.

## What it does not check

- It does not search for malware or signs of a break-in. A shop that lacked a patch for some time should be checked for
  that too, for example with the security scan of Adobe.
- Extensions that were not installed from packagist.org, for example from the Adobe Commerce Marketplace, from the
  repository of a vendor or in `app/code`, are not compared with known security holes.
- The solution compares the requirements of the installed packages, but does not run Composer. In rare cases, Composer
  needs to update other packages too, for example with the option `-W`.
- Some patches are only available to customers of Adobe Commerce. The module reports them, but cannot compare them with
  the files.

## Notifications

- **Admin**: a message at the top of the admin as long as there are problems. It also appears if the shop was not
  completely checked for more than a day, for example because cron does not run.
- **Email**: at once about new problems, again every day until they are solved, and once when all are solved. An email
  is also sent if the check cannot reach one of its sources for more than a day. Emails need a running cron.
- **Email about solutions**: as soon as there is a solution for a security hole that had none, also for ignored
  problems. Until then, holes that are not critical do not cause daily emails.
- **Report**: System > Tools > Security Patches lists all problems with their CVE numbers and what to do, and has a
  button to check the shop now.

## Command

```bash
bin/magento security:patches:check
```

Checks the shop now and lists the problems. The exit code is 1 if there are problems and 2 if a source was not available,
for example for a deployment or a monitoring. It also sends the emails.

## Configuration

Stores > Configuration > Infrangible Solutions > Security Patches:

- **Check > Enable**: the regular check, on by default.
- **Check > Frequency**: every hour (default), every 6 hours or every day.
- **Check > Check Packages**: compares the packages from packagist.org with known security holes, on by default.
- **Check > Ignored Problems**: the IDs of problems that should not be reported, for example of a patch that cannot be
  compared because of own changes. The report still lists them separately.
- **Emails > Enable**, **Receivers**: one address per line, by default the general contact of the shop. The sample
  addresses of Magento (`@example.com`) get no emails.
- **Emails > Reminder After Days**: 1 by default, 0 for no reminders.

## Connections

The server of the shop connects to `repo.magento.com` (patches), `api.github.com` and `raw.githubusercontent.com`
(releases, packages of Adobe), `packagist.org` (security holes) and `repo.packagist.org` (versions of the packages with
holes). Nothing about the shop is sent, except the names of the packages from packagist.org to these two servers of
Packagist, without their versions. Names of private packages are not sent. Patch files are checked against the checksum
of Adobe and kept in `var/infrangible/security_patches`.

## Requirements

- Magento Open Source or Adobe Commerce 2.4.6 or newer
- PHP 8.1 or newer

## Installation

```bash
composer require infrangible/m2-security-patches
bin/magento module:enable Infrangible_SecurityPatches
bin/magento setup:upgrade
bin/magento cache:flush
```

In production mode, also run `bin/magento setup:di:compile`.

## License

Infrangible Security Patches is licensed under the MIT License - see the LICENSE file for details.
