# Agent Guide

`drago-ex/project-keycloak` (type drago-tools-resource, PHP >=8.3 <9, `migration-priority` 10): sign-in of Drago
Project through Keycloak (library drago-ex/keycloak) with the roles of the local table `user_roles` of
drago-ex/project-permission, plus `bin/keycloak-admin`. The workspace rules are in `../AGENTS.md`; dependencies are in
`composer.json`.

It is the alternative of drago-ex/project-auth (`conflict` in `composer.json`): both have `Sign`, the columns of the table `users`
and `App\Model\User\UserEntity`/`UserRepository`, so a project has one or the other. Roles come from `user_roles`
(user's decision), never from claims or groups of Keycloak; Keycloak only identifies the user.

## Layout
- `migrations/001_users.sql`: `ALTER TABLE users` of project-permission (priority 5, so it runs first; `id`,
  `username VARCHAR(255)`, `email` NULL UNIQUE): adds `keycloak_id` = `sub` (unique), `name`, `signed_in_at`. `user_roles` with
  its foreign key is in project-permission too, as `UserRoleEntity` and `UserRoleRepository`. A migration that ran must never change, not even its
  comments: drago-ex/migration refuses a changed checksum.
- `resources/app/Model/User`: `KeycloakAuthenticator`, `UserRepository`, `UserEntity`.
- `resources/app/Presentation/Sign`: `SignPresenter`, `SignRouter`, `7.conf.neon`, `acl.neon` (guest allowed).
- `resources/backend/acl.neon`: the administrator-only `Backend:Admin`, installed by `replace` (`replace-once`,
  priority 100) over the open `Admin/acl.neon` of project-backend, and `resources/backend/permission-acl.neon` over
  the open `Permission/acl.neon` of project-permission, as project-auth does.
- `resources/local/keycloak.neon`: the template of the settings of the environment (outside git of the project). The commented `admin`/`directory`
  sections turn on the read-only `UserDirectory` of drago-ex/keycloak (3.1.1: the email search of an LDAP federation
  without import); roles never come from it. The readme says how to find the attribute names and what LDAP cannot do.
- `bin/keycloak-admin`, `tests/`.

## How it works
- The ACL (`Authorization` of drago-ex/permission) sends a guest to `:Sign:in` with a `backlink`. `KeycloakAdapter`
  runs in `onStartup` (after the ACL check, inject methods go from parent to child) and redirects to Keycloak or
  loads the resource owner; `actionIn()` signs in and restores the request. The sign-in must stay in the action, not
  in `startup()` of other presenters: `onStartup` runs before `startup()`, so the ACL would redirect first.
- `KeycloakAuthenticator` is the `Authenticator` service only to be the `IdentityHandler` of `Nette\Security\User`:
  the session keeps the id, `wakeupIdentity()` loads the user and the roles on every request. `authenticate()` with
  a name and a password always fails. Roles unknown to the authorizator are dropped, none left means `Role::User`.
- `7.conf.neon`: the configs are loaded by the number of the name (drago-ex/bootstrap), so the route of `Sign` is
  added to `router` before Backend (8) and Front (9), whose `<presenter>/<action>` would catch `sign/in`.
- `Sign:out` requires a same-origin request (`#[Requires(sameOrigin: true)]`) and passes the access token for the
  `id_token_hint` of Keycloak's logout.
- No templates: every action redirects.
- `tests/bootstrap.php` autoloads `resources/app`, then `.dev-resource/app` (files of the dependencies by
  `drago-install --dev`, not committed).

## Commands
```bash
composer phpstan
composer tester
```
