# `pes/pes-mail`

Mail sending via PHPMailer.

The package ships `Mail`, `Assembly`, and the abstract template registry
(`ParamsTemplatesInterface` / `ParamsTemplatesAbstract`). Concrete SMTP hosts,
accounts, and passwords belong in the consuming application, which subclasses
`ParamsTemplatesAbstract` and implements `create(string $name)`.

**BC:** `Pes\Mail\ParamsTemplates` with built-in SMTP templates was removed.
Call sites keep the static `params(string $name): AssemblyInterface` API on the
application subclass.

Part of the [PES](https://github.com/box4pes/pes) framework monorepo (release line **8.27**). Install via Packagist once published, or develop against the monorepo path repositories.

License: MIT.
