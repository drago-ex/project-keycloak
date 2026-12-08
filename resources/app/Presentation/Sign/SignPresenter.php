<?php declare(strict_types=1);

namespace App\Presentation\Sign;

use App\Model\User\KeycloakAuthenticator;
use App\Presentation\BasePresenter;
use Dibi\Exception;
use Drago\Keycloak\KeycloakAdapter;
use Drago\Keycloak\KeycloakSessions;
use Drago\Permission\PrivilegeResolver;
use Nette\Application\AbortException;
use Nette\Application\Attributes\Requires;
use Nette\Application\BadRequestException;
use Nette\Application\UI\InvalidLinkException;
use Nette\Security\AuthenticationException;
use Stevenmaguire\OAuth2\Client\Provider\Keycloak;


/**
 * Sign-in through Keycloak, the target of the guests that the ACL (Authorization of drago-ex/permission) sends
 * to :Sign:in. Its startup (KeycloakAdapter) sends a guest to Keycloak, and on the way back with the authorization
 * code it loads the Keycloak user; actionIn() then signs the user in with the roles of the local table user_roles.
 * The actions have no templates, each of them redirects.
 */
final class SignPresenter extends BasePresenter
{
	use KeycloakAdapter;

	/** Where a signed-in user goes when there is no page to return to; change it to the project's own page. */
	private const string SignedInDestination = ':Backend:Admin:';

	/** Where a signed-in user goes who may not open SignedInDestination, and where the sign-out returns. */
	private const string FallbackDestination = ':Front:Home:';


	public function __construct(
		private readonly Keycloak $keycloak,
		private readonly KeycloakSessions $keycloakSessions,
		private readonly KeycloakAuthenticator $authenticator,
	) {
		parent::__construct();
	}


	/**
	 * @throws AbortException
	 * @throws BadRequestException
	 * @throws Exception
	 */
	public function actionIn(): void
	{
		$user = $this->getUser();
		$owner = $this->keycloakSessions->getItems()->resourceOwner;

		if (!$user->isLoggedIn() && $owner !== null) {
			try {
				$user->login($this->authenticator->authenticateOwner($owner));

			} catch (AuthenticationException $e) {
				$this->keycloakSessions->remove();
				$this->error($e->getMessage(), 403);
			}
		}

		// the page the ACL sent the guest from; restoreRequest() ignores an unknown key or one of another user
		$this->restoreRequest($this->keycloakSessions->getItems()->backlink ?? '');
		$this->redirect($this->signedInDestination());
	}


	/**
	 * Signs out of the application and of Keycloak, which returns to FallbackDestination. Only from a page of this
	 * site, so a link elsewhere cannot sign the user out.
	 * @throws AbortException
	 * @throws InvalidLinkException
	 */
	#[Requires(sameOrigin: true)]
	public function actionOut(): void
	{
		$accessToken = $this->keycloakSessions->getItems()->accessToken;
		$this->getUser()->logout(true);
		$this->keycloakSessions->remove();

		$this->redirectUrl($this->keycloak->getLogoutUrl([
			'access_token' => $accessToken,
			'redirect_uri' => $this->link('//' . self::FallbackDestination),
		]));
	}


	/**
	 * SignedInDestination when the user may open it, otherwise FallbackDestination. Checked like the Authorization
	 * trait of drago-ex/permission does (the action of the presenter); without an authorizator all is allowed.
	 */
	private function signedInDestination(): string
	{
		$user = $this->getUser();
		if ($user->getAuthorizatorIfExists() === null) {
			return self::SignedInDestination;
		}

		// ':Backend:Admin:' -> resource 'Backend:Admin', action and privilege 'default'
		$destination = ltrim(self::SignedInDestination, ':');
		$separator = (int) strrpos($destination, ':');
		$resource = substr($destination, 0, $separator);
		$action = substr($destination, $separator + 1) ?: 'default';

		return PrivilegeResolver::isAllowed($user, $resource, $action)
			? self::SignedInDestination
			: self::FallbackDestination;
	}
}
