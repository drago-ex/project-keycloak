<?php declare(strict_types=1);

namespace App\Model\User;

use Dibi\Exception;
use Drago\Permission\Role;
use Nette\Security\AuthenticationException;
use Nette\Security\Authenticator;
use Nette\Security\Authorizator;
use Nette\Security\IdentityHandler;
use Nette\Security\IIdentity;
use Nette\Security\Permission;
use Nette\Security\SimpleIdentity;
use Stevenmaguire\OAuth2\Client\Provider\KeycloakResourceOwner;


/**
 * Signs in the users of Keycloak with the roles of the local table user_roles (drago-ex/project-permission).
 * Keycloak only proves who the user is; what the user may do is set in the permission administration.
 * As IdentityHandler it loads the roles again on every request, so a changed role applies at once and a deleted
 * user is signed out.
 */
readonly class KeycloakAuthenticator implements Authenticator, IdentityHandler
{
	public function __construct(
		private UserRepository $userRepository,
		private UserRoleRepository $userRoleRepository,
		private ?Authorizator $authorizator = null,
	) {
	}


	/**
	 * The users sign in through Keycloak only (SignPresenter), never by a name and a password.
	 * @throws AuthenticationException
	 */
	public function authenticate(string $username, string $password): SimpleIdentity
	{
		throw new AuthenticationException('Sign in through Keycloak.');
	}


	/**
	 * Identity of the user signed in by Keycloak; the first sign-in creates the local user with the role "user".
	 * @throws AuthenticationException
	 * @throws Exception
	 */
	public function authenticateOwner(KeycloakResourceOwner $owner): SimpleIdentity
	{
		$keycloakId = $owner->getId();
		if ($keycloakId === null || $keycloakId === '') {
			throw new AuthenticationException('Keycloak did not return the user id.');
		}

		$user = $this->userRepository->saveFromKeycloak(
			keycloakId: $keycloakId,
			username: $owner->getUsername() ?? $owner->getEmail() ?? $keycloakId,
			name: $owner->getName(),
			email: $owner->getEmail(),
		);

		return $this->createIdentity($user);
	}


	/** Only the id is kept in the session, the rest is loaded by wakeupIdentity(). */
	public function sleepIdentity(IIdentity $identity): SimpleIdentity
	{
		return new SimpleIdentity($identity->getId());
	}


	/** @throws Exception */
	public function wakeupIdentity(IIdentity $identity): ?SimpleIdentity
	{
		$id = $identity->getId();
		$user = is_numeric($id) ? $this->userRepository->findUser((int) $id) : null;
		return $user !== null ? $this->createIdentity($user) : null;
	}


	/** @throws Exception */
	private function createIdentity(UserEntity $user): SimpleIdentity
	{
		return new SimpleIdentity(
			id: $user->id,
			roles: $this->getRoles($user->id),
			data: [
				UserEntity::ColumnUsername => $user->username,
				UserEntity::ColumnName => $user->name,
				UserEntity::ColumnEmail => $user->email,
			],
		);
	}


	/**
	 * The roles of the user known to the ACL (a removed custom role may still be stored); "user" when none is left,
	 * so every signed-in user has the basics of the user role.
	 * @return list<string>
	 * @throws Exception
	 */
	private function getRoles(int $userId): array
	{
		$roles = $this->userRoleRepository->getRoles($userId);
		if ($this->authorizator instanceof Permission) {
			$roles = array_values(array_filter($roles, $this->authorizator->hasRole(...)));
		}

		return $roles ?: [Role::User];
	}
}
