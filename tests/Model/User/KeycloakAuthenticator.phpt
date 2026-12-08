<?php declare(strict_types=1);

/**
 * Test: App\Model\User\KeycloakAuthenticator
 */

use App\Model\User\KeycloakAuthenticator;
use App\Model\User\UserEntity;
use App\Model\User\UserRepository;
use App\Model\User\UserRoleRepository;
use Dibi\Connection;
use Drago\Permission\Role;
use Nette\Security\AuthenticationException;
use Nette\Security\Permission;
use Nette\Security\SimpleIdentity;
use Stevenmaguire\OAuth2\Client\Provider\KeycloakResourceOwner;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


/** The users in memory: saveFromKeycloak() creates or refreshes the row of the Keycloak id. */
function createUsers(): UserRepository
{
	return new class (new Connection(['driver' => 'mysqli', 'lazy' => true])) extends UserRepository {
		/** @var array<string, UserEntity> */
		public array $users = [];


		public function findUser(int $id): ?UserEntity
		{
			foreach ($this->users as $user) {
				if ($user->id === $id) {
					return $user;
				}
			}

			return null;
		}


		public function saveFromKeycloak(string $keycloakId, string $username, ?string $name, ?string $email): UserEntity
		{
			$user = $this->users[$keycloakId] ?? new UserEntity;
			$user->id ??= count($this->users) + 1;
			$user->keycloakId = $keycloakId;
			$user->username = $username;
			$user->name = $name;
			$user->email = $email;
			return $this->users[$keycloakId] = $user;
		}
	};
}


/** @param array<int, list<string>> $roles */
function createRoles(array $roles = []): UserRoleRepository
{
	return new readonly class (new Connection(['driver' => 'mysqli', 'lazy' => true]), $roles) extends UserRoleRepository {
		/** @param array<int, list<string>> $roles */
		public function __construct(
			Connection $connection,
			private array $roles,
		) {
			parent::__construct($connection);
		}


		public function getRoles(int $userId): array
		{
			return $this->roles[$userId] ?? [];
		}
	};
}


function createAcl(): Permission
{
	$acl = new Permission;
	$acl->addRole(Role::Guest);
	$acl->addRole(Role::User, Role::Guest);
	$acl->addRole(Role::Admin, Role::User);
	return $acl;
}


test('The first sign-in creates the user with the role "user" and the data of Keycloak', function () {
	$users = createUsers();
	$authenticator = new KeycloakAuthenticator($users, createRoles(), createAcl());

	$identity = $authenticator->authenticateOwner(new KeycloakResourceOwner([
		'sub' => 'f3a1',
		'preferred_username' => 'jnovak',
		'name' => 'Jan Novák',
		'email' => 'jan@example.com',
	]));

	Assert::same(1, $identity->getId());
	Assert::same([Role::User], $identity->getRoles());
	Assert::same('jnovak', $identity->getData()['username']);
	Assert::same('Jan Novák', $identity->getData()['name']);
	Assert::count(1, $users->users);
});


test('The next sign-in keeps the id and takes the roles of user_roles', function () {
	$users = createUsers();
	$authenticator = new KeycloakAuthenticator($users, createRoles([1 => [Role::Admin]]), createAcl());

	$authenticator->authenticateOwner(new KeycloakResourceOwner(['sub' => 'f3a1', 'preferred_username' => 'old']));
	$identity = $authenticator->authenticateOwner(new KeycloakResourceOwner(['sub' => 'f3a1', 'preferred_username' => 'new']));

	Assert::same(1, $identity->getId());
	Assert::same([Role::Admin], $identity->getRoles());
	Assert::same('new', $identity->getData()['username']);
});


test('Without a preferred username the email, then the Keycloak id is the username', function () {
	$authenticator = new KeycloakAuthenticator(createUsers(), createRoles());

	$byEmail = $authenticator->authenticateOwner(new KeycloakResourceOwner(['sub' => 'a', 'email' => 'a@example.com']));
	$byId = $authenticator->authenticateOwner(new KeycloakResourceOwner(['sub' => 'b']));

	Assert::same('a@example.com', $byEmail->getData()['username']);
	Assert::same('b', $byId->getData()['username']);
});


test('A user without the Keycloak id is refused', function () {
	$authenticator = new KeycloakAuthenticator(createUsers(), createRoles());

	Assert::exception(
		fn() => $authenticator->authenticateOwner(new KeycloakResourceOwner(['preferred_username' => 'jnovak'])),
		AuthenticationException::class,
	);
});


test('A role unknown to the ACL is dropped, and with none left the user has the role "user"', function () {
	$users = createUsers();
	$authenticator = new KeycloakAuthenticator($users, createRoles([1 => ['removed-role']]), createAcl());

	$identity = $authenticator->authenticateOwner(new KeycloakResourceOwner(['sub' => 'f3a1']));

	Assert::same([Role::User], $identity->getRoles());
});


test('A name and a password never sign in', function () {
	$authenticator = new KeycloakAuthenticator(createUsers(), createRoles());

	Assert::exception(
		fn() => $authenticator->authenticate('jnovak', 'secret'),
		AuthenticationException::class,
	);
});


test('The session keeps only the id; waking up loads the current roles, a deleted user is signed out', function () {
	$users = createUsers();
	$authenticator = new KeycloakAuthenticator($users, createRoles([1 => [Role::Admin]]), createAcl());
	$identity = $authenticator->authenticateOwner(new KeycloakResourceOwner(['sub' => 'f3a1']));

	$sleeping = $authenticator->sleepIdentity($identity);
	Assert::same(1, $sleeping->getId());
	Assert::same([], $sleeping->getData());

	$awake = $authenticator->wakeupIdentity($sleeping);
	Assert::type(SimpleIdentity::class, $awake);
	Assert::same([Role::Admin], $awake->getRoles());

	Assert::null($authenticator->wakeupIdentity(new SimpleIdentity(2)));
});
