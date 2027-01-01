Netgen Site Bundle
==================

Netgen Site Bundle is an Ibexa bundle that implements common features that are used
by Netgen to implement websites.

Table of the bundle
-------------------

`nguser_setting` holds which users have activated their account. The bundle writes to it whenever an enabled user is
created. Every install type of `exponential:install` creates it, through a migration of the bundle.

A project that was installed earlier, or that gets the bundle later, creates it with its next migrations:

```bash
php bin/console ibexa:doctrine:migrations:migrate
```

The following command creates only this table. It works on MySQL, MariaDB, PostgreSQL and SQLite, can be repeated
and never changes a table that exists. When it creates the table, the enabled users the project already has get their row,
also those whose creation ended in an error because the table was missing:

```bash
php bin/console ngsite:database:create-tables --dump-sql   # shows the statements, changes nothing
php bin/console ngsite:database:create-tables
```

The same without the console:

```sql
CREATE TABLE IF NOT EXISTS nguser_setting (
    user_id INTEGER DEFAULT 0 NOT NULL,
    is_activated INTEGER DEFAULT 0 NOT NULL,
    PRIMARY KEY (user_id)
);
-- only right after the table was created
INSERT INTO nguser_setting (user_id, is_activated) SELECT user_id, 1 FROM ibexa_user_setting WHERE is_enabled = 1;
```

Installation & license
----------------------

This package is not intended to be used standalone, but is instead designed to be used as
a base bundle for Netgen sites based on Ibexa, like [Netgen Media Site](https://github.com/netgen/media-site).

Licensed under [GPLv2](LICENSE)

## Copyright

Copyright (C) 1998 - 2026 Exponential Foundation and 7x; All rights reserved.

The copyright notices of the original authors stay valid.
