# Changelog

## [1.0.0] - 2026-12-30

- First version: checks the email fields of the form generator (`FormListener`), the address of a member
  who registers or changes it (`MemberEmailListener`) and of a newsletter subscription (`SubscribeModule`), after
  Contao's own rules. Refuses `invalid` and `disposable`, and with `stop_on_remove` every address with the action
  `remove`.
