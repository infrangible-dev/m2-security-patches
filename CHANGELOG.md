# Changelog

## 1.1.0

- Finds out for each security hole of a package whether a version without it can be installed, and what prevents that.
- Sends an email as soon as there is a solution for a problem that had none, also for ignored problems.
- Problems without a solution that are not critical no longer cause daily emails.
- The command and the list of ignored problems show how to solve a problem.

## 1.0.0

- Finds missing security patches of Adobe by comparing them with the files of the shop, also the monthly patches that do
  not change the version of Magento.
- Finds old security releases of Magento, and packages with known security holes.
- Checks every hour, with a message in the admin, emails, a report and the command `security:patches:check`.
