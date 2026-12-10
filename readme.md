# Drago Project Keycloak

Sign-in of Drago Project through Keycloak, with the roles of the permission administration: Keycloak proves who the
user is, the project decides what the user may do.

[![PHP version](https://badge.fury.io/ph/drago-ex%2Fproject-keycloak.svg)](https://badge.fury.io/ph/drago-ex%2Fproject-keycloak)
[![Tests](https://github.com/drago-ex/project-keycloak/actions/workflows/tests.yml/badge.svg)](https://github.com/drago-ex/project-keycloak/actions/workflows/tests.yml)
[![Coding Style](https://github.com/drago-ex/project-keycloak/actions/workflows/coding-style.yml/badge.svg)](https://github.com/drago-ex/project-keycloak/actions/workflows/coding-style.yml)

## Requirements

- PHP >= 8.3, < 9
- MySQL or MariaDB
- [Drago Project](https://github.com/drago-ex/project)
- A Keycloak server with a client of the application

## Installation

```bash
composer require drago-ex/project-keycloak
```

[Project Tools](https://github.com/drago-ex/project-tools) copies the files of the package into the project,
where you adapt them. It is the sign-in of the project instead of
[Project Auth](https://github.com/drago-ex/project-auth): the two packages cannot be installed together.

## How It Works

- A guest on a page the ACL does not allow is sent to `:Sign:in` by the `Authorization` trait of
  [Drago Permission](https://github.com/drago-ex/permission), as with any sign-in.
- `Sign:in` sends the guest to Keycloak ([Drago Keycloak](https://github.com/drago-ex/keycloak): state and PKCE)
  and on the way back signs the user in. The first sign-in creates the user in the table `users`, by the id (`sub`)
  of Keycloak; every sign-in refreshes the name and the email.
- The roles are those of the table `user_roles` of [Project Permission](https://github.com/drago-ex/project-permission),
  set in the permission administration; a user without a role has the role `user`. They are loaded on every request,
  so a changed role applies at once and a deleted user is signed out.
- After signing in the user returns to the page they came from, otherwise to the administration when the role may
  open it, otherwise to the home page (`SignPresenter::SignedInDestination`, `FallbackDestination`).
- `Sign:out` signs out of the application and of Keycloak, which returns to the home page.

Every user of the Keycloak realm (of its client) may sign in and gets the role `user`. To let in only some of them,
throw `AuthenticationException` in `KeycloakAuthenticator::authenticateOwner()`.

## Configuration

The settings of your Keycloak are in `local/keycloak.neon`, outside git (copied by the installation, fill it in):

```neon
keycloak:
	authServerUrl: https://sso.example.com
	realm: realm-name
	clientId: client-id

	# only for a confidential client (Client authentication on)
	# clientSecret: secret

	version: 26.0.0
```

`app/Presentation/Sign/7.conf.neon` registers the extension, the redirect URI `/sign/in` and the route. The number
in its name loads it before the configs of Backend (8) and Front (9), so the route `sign/…` comes before
`<presenter>/<action>` of the front module.

In the client of Keycloak allow:
- Valid redirect URIs: `https://your-domain/sign/in` (also with the language, e.g. `https://your-domain/*`)
- Valid post logout redirect URIs: the home page

### Directory of users

To find the users of the realm (employees) with their names, emails and attributes, also those who have not signed
in yet, uncomment `admin` and `directory` in `local/keycloak.neon`. It needs a second, confidential client of Keycloak
with only Service accounts roles on, whose service account has the role `view-users` of `realm-management`; it only
reads. The fields map the attributes of your realm to the names the application uses, so every realm can call them
its own way:

```neon
keycloak:
	admin:
		clientId: directory-client
		clientSecret: secret

	directory:
		fields:
			employeeNumber: attributes.employeeNumber
			department: attributes.department
		searchBy: [employeeNumber]
```

The extension then registers `Drago\Keycloak\Admin\UserDirectory` (`search()`, `find()`, `findBy()`, see
[Drago Keycloak](https://github.com/drago-ex/keycloak)). The roles are still given in the permission administration.

When the client is in another realm than the users (e.g. `master`), add `tokenRealm: master` to `admin`; the token
of that realm then reads the users of `realm`. A client of `master` usually has more rights than reading, so a client
of the realm itself with only `view-users` is safer.

#### Which attributes your realm has

The names of the fields come from the Admin API, which may differ from the claims of the sign-in: a mapper of the
client may send the attribute `jobTitle` as the claim `job`. Look at one user in the administration console of Keycloak
(Users → a user → Attributes), or read them once through the directory:

```php
$user = $directory->findBy('username', 'some.user');
array_keys($user?->representation['attributes'] ?? []);   // the names to use as attributes.<name>
```

Map only what the application needs. An attribute with a personal identification number or a private contact does
not belong to the fields: what is mapped can be shown and searched in the application.

#### LDAP federation

When the realm reads the users from LDAP without import (the ids look like `f:<provider id>:<LDAP id>`), Keycloak asks
LDAP for every search:
- an attribute cannot be searched (the parameter `q`), so leave `searchBy` empty and find people by their name, email
  or username; `findBy()` of an attribute finds nobody;
- the email may be searched in another LDAP attribute than the one Keycloak returns, so the exact search by the email
  finds nobody; from drago-ex/keycloak 3.1.1 `findBy('email', …)` and `search()` of a whole email fall back to the
  full-text search of the part before `@`. When that part is not the beginning of the name or the username
  (`jsm@…` of John Smith), the person is found only by the name;
- listing all users is slow (every user comes from LDAP), so the directory reads only what is searched.

## Database

The connection is `local/db.neon` of the project; [Docker Database](https://github.com/drago-ex/project-docker-db)
adds the database and this file. The tables `users` and `user_roles` come from
[Project Permission](https://github.com/drago-ex/project-permission), whose migrations run first; the migration of
this package adds the id of Keycloak, the name and the time of the last sign-in to `users` (the email is in its base):

```bash
php vendor/bin/migration db:migrate --packages
```

## Administrator

The users come from Keycloak, so the administrator is a user who has signed in once. Then give them the role:

```bash
php vendor/bin/keycloak-admin <username>
```

The other roles are set in the permission administration.

## Administration

The installation replaces `app/Presentation/Backend/Admin/acl.neon` of Project Backend and
`app/Presentation/Backend/Permission/acl.neon` of Project Permission (once) with the ones without the rule for guests:
with the sign-in the administration and the roles and permissions are for the administrator and the roles given them.
The menu (`Backend/Menu/acl.neon`) stays open; remove its rule for guests too when it should not be.

The sign-out link of the administration belongs to the project, e.g. in `app/Presentation/Backend/@navbar-user.latte`:

```latte
{var $identity = $user->getIdentity()}
{var $name = $user->isLoggedIn() && $identity ? ($identity->name ?? $identity->username) : ('Guest'|translate)}
...
<li n:if="$user->isLoggedIn()">
	<a class="dropdown-item" n:href=":Sign:out">
		<i class="bi bi-box-arrow-right me-2" aria-hidden="true"></i>
		{='Sign out'|translate}
	</a>
</li>
```
