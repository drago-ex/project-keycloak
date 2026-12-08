--
--  Users signed in through Keycloak
-- ---------------------------------
-- Keycloak keeps the accounts and the passwords; the project keeps a row for each user who has signed in, so the
-- roles of user_roles (drago-ex/project-permission) and the permission administration have an id to refer to.
-- keycloak_id is the subject (sub) of Keycloak; the name and the email are refreshed on every sign-in.
CREATE TABLE users (
    id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
    keycloak_id VARCHAR(255) NOT NULL,
    username VARCHAR(255) NOT NULL,
    name VARCHAR(255) NULL,
    email VARCHAR(254) NULL,
    signed_in_at DATETIME NULL,
    CONSTRAINT uq_users_keycloak_id UNIQUE (keycloak_id)
)
    ENGINE = InnoDB
    DEFAULT CHARSET = utf8mb4
    COLLATE = utf8mb4_unicode_ci;

-- The table user_roles belongs to drago-ex/project-permission, whose migrations run first; the roles of a deleted
-- user go with it.
ALTER TABLE user_roles
    ADD CONSTRAINT fk_user_roles_user
        FOREIGN KEY (user_id)
            REFERENCES users (id)
            ON DELETE CASCADE;
