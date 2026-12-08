<?php declare(strict_types=1);

namespace App\Model\User;

use Dibi\Connection;
use Dibi\Exception;
use Drago\Database\Table;


/** The users signed in through Keycloak (table users). */
class UserRepository
{
	/** @var Table<UserEntity> */
	public Table $table;


	public function __construct(Connection $db)
	{
		$this->table = new Table($db, UserEntity::Table, UserEntity::ColumnId, UserEntity::class);
	}


	/** @throws Exception */
	public function findUser(int $id): ?UserEntity
	{
		return $this->table->get($id)->record();
	}


	/** @throws Exception */
	public function findUserByUsername(string $username): ?UserEntity
	{
		return $this->table->find(UserEntity::ColumnUsername, $username)->record();
	}


	/**
	 * Creates the user on the first sign-in, otherwise refreshes the name and the email from Keycloak.
	 * @throws Exception
	 */
	public function saveFromKeycloak(string $keycloakId, string $username, ?string $name, ?string $email): UserEntity
	{
		$values = [
			UserEntity::ColumnKeycloakId => $keycloakId,
			UserEntity::ColumnUsername => $username,
			UserEntity::ColumnName => $name,
			UserEntity::ColumnEmail => $email,
			UserEntity::ColumnSignedInAt => new \DateTimeImmutable,
		];

		$update = $values;
		unset($update[UserEntity::ColumnKeycloakId]);

		$this->table->getConnection()->query(
			'INSERT INTO %n %v ON DUPLICATE KEY UPDATE %a',
			UserEntity::Table,
			$values,
			$update,
		);

		$user = $this->table->find(UserEntity::ColumnKeycloakId, $keycloakId)->record();
		return $user ?? throw new \LogicException("User '$keycloakId' was saved but not found.");
	}
}
