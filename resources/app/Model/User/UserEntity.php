<?php declare(strict_types=1);

namespace App\Model\User;

use Drago\Database\Entity;


/** A user signed in through Keycloak (table users of migrations/001_users.sql). */
class UserEntity extends Entity
{
	public const string Table = 'users',
		ColumnId = 'id',
		ColumnKeycloakId = 'keycloak_id',
		ColumnUsername = 'username',
		ColumnName = 'name',
		ColumnEmail = 'email',
		ColumnSignedInAt = 'signed_in_at';

	public int $id;
	public string $keycloakId;
	public string $username;
	public ?string $name = null;
	public ?string $email = null;
	public ?\DateTimeInterface $signedInAt = null;
}
