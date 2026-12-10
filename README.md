<!--
  - SPDX-FileCopyrightText: 2017 Nextcloud GmbH and Nextcloud contributors
  - SPDX-License-Identifier: AGPL-3.0-or-later
-->
# Full text search - Files

[![REUSE status](https://api.reuse.software/badge/github.com/nextcloud/files_fulltextsearch)](https://api.reuse.software/info/github.com/nextcloud/files_fulltextsearch)
[![Scrutinizer Code Quality](https://scrutinizer-ci.com/g/nextcloud/files_fulltextsearch/badges/quality-score.png?b=master)](https://scrutinizer-ci.com/g/nextcloud/files_fulltextsearch/?branch=master)

_Full text search - Files_ is an extension app to the _Full text search_ framework

It allows you to index the content of your users' files.



### Documentation

[Can be found on the Wiki](https://github.com/nextcloud/files_fulltextsearch/wiki)

## Audit log

With the Auditing / Logging app (`admin_audit`) enabled, these actions are written to the audit log:

| Operation | Logged when |
| --- | --- |
| `files_fulltextsearch.settings.updated` | An admin changes the files full text search settings in the admin settings or with `occ files_fulltextsearch:configure` (setting names are logged, not their values) |
