<?php declare(strict_types=1);

/**
 * Test: App\Presentation\Sign\SignRouter
 */

use App\Presentation\Sign\SignRouter;
use Nette\Http\Request;
use Nette\Http\UrlScript;
use Tester\Assert;

require __DIR__ . '/../../bootstrap.php';


function matchUrl(string $path): ?array
{
	return SignRouter::create()->match(new Request(new UrlScript("http://localhost/$path", '/')));
}


test('The sign-in and the sign-out have their own URL, also with the language', function () {
	Assert::equal(['presenter' => 'Sign', 'action' => 'in', 'lang' => 'cs'], matchUrl('sign/in'));
	Assert::equal(['presenter' => 'Sign', 'action' => 'in', 'lang' => 'cs'], matchUrl('sign/'));
	Assert::equal(['presenter' => 'Sign', 'action' => 'out', 'lang' => 'en'], matchUrl('en/sign/out'));
});


test('Other actions and pages are left to the other routers', function () {
	Assert::null(matchUrl('sign/up'));
	Assert::null(matchUrl('home/default'));
});
