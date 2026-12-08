# Agent Guide

`drago-ex/project-keycloak` (type drago-tools-resource, PHP >=8.3 <9, `migration-priority` 10): sign-in of Drago
Project through Keycloak (library drago-ex/keycloak) with the roles of the local table `user_roles` of
drago-ex/project-permission, plus `bin/keycloak-admin`. The workspace rules are in `../AGENTS.md`; dependencies are in
`composer.json`.

It is the alternative of drago-ex/project-auth (`conflict` in `composer.json`): both have `Sign`, the table `users`
and `App\Model\User\UserEntity`/`UserRepository`, so a project has one or the other. Roles come from `user_roles`
(user's decision), never from claims or groups of Keycloak; Keycloak only identifies the user.

## Layout
- `migrations/001_users.sql`: `users` (`keycloak_id` = `sub`, unique; `username`, `name`, `email`, `signed_in_at`)
  and the foreign key of `user_roles.user_id` to `users`. A migration that ran must never change, not even its
  comments: drago-ex/migration refuses a changed checksum.
- `resources/app/Model/User`: `KeycloakAuthenticator`, `UserRepository`, `UserEntity`.
- `resources/app/Presentation/Sign`: `SignPresenter`, `SignRouter`, `7.conf.neon`, `acl.neon` (guest allowed).
- `resources/backend/acl.neon`: the administrator-only `Backend:Admin`, installed by `replace` (`replace-once`,
  priority 100) over the open `Admin/acl.neon` of project-backend, as project-auth does.
- `resources/local/keycloak.neon`: the template of the settings of the environment (outside git of the project).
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
