--
--  Users signed in through Keycloak
-- ---------------------------------
-- Keycloak keeps the accounts and the passwords; the project keeps a row for each user who has signed in, so the
-- roles of user_roles and the permission administration have an id to refer to. The table users (id, username,
-- email) and user_roles come from drago-ex/project-permission, whose migrations run first; the sign-in adds its own
-- columns. keycloak_id is the subject (sub) of Keycloak; the name and the email are refreshed on every sign-in.
ALTER TABLE users
    ADD keycloak_id VARCHAR(255) NOT NULL,
    ADD name VARCHAR(255) NULL,
    ADD signed_in_at DATETIME NULL,
    ADD CONSTRAINT uq_users_keycloak_id UNIQUE (keycloak_id);
