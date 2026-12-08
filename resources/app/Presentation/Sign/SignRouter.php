<?php declare(strict_types=1);

namespace App\Presentation\Sign;

use Nette;
use Nette\Application\Routers\RouteList;


final class SignRouter
{
	use Nette\StaticClass;

	public static function create(): RouteList
	{
		$router = new RouteList;
		$router->addRoute('[<lang=cs cs|en>/]sign/<action in|out>', 'Sign:in');

		return $router;
	}
}
