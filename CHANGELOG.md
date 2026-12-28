# Changelog

## 1.0.0

- Finds missing security patches of Adobe by comparing them with the files of the shop, also the monthly patches that do
  not change the version of Magento.
- Finds old security releases of Magento, and packages with known security holes.
- Checks every hour, with a message in the admin, emails, a report and the command `security:patches:check`.
