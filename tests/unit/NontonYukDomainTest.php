<?php

declare(strict_types=1);

use App\Controllers\Api\AdminController;
use App\Controllers\Api\BaseApiController;
use App\Filters\SecurityHeadersFilter;
use App\Libraries\Auth;
use CodeIgniter\Test\CIUnitTestCase;
use Config\Services;

/**
 * Unit tests covering NontonYuk RBAC state, media path validation,
 * PostgreSQL presenter casting, and HTTP security headers.
 *
 * @internal
 */
final class NontonYukDomainTest extends CIUnitTestCase
{
    /**
     * @var list<string>
     */
    protected $setUpMethods = [
        'resetFactories',
        'mockCache',
    ];

    public function testAuthLibraryHoldsRoleAndIdCorrectly(): void
    {
        Auth::set([
            'user_id'   => '42',
            'full_name' => 'Admin Medan',
            'email'     => 'admin@nontonyuk.id',
            'role'      => 'admin',
        ]);

        $this->assertSame(42, Auth::id());
        $this->assertTrue(Auth::isAdmin());

        Auth::set([
            'user_id'   => 7,
            'full_name' => 'Satria',
            'email'     => 'satria@nontonyuk.id',
            'role'      => 'customer',
        ]);

        $this->assertSame(7, Auth::id());
        $this->assertFalse(Auth::isAdmin());
    }

    public function testSafeMediaPathBlocksTraversalAndInsecureSchemes(): void
    {
        $controller = new AdminController();
        $method     = new ReflectionMethod($controller, 'isSafeMediaPath');

        $this->assertTrue($method->invoke($controller, '/posters/dune2.jpg'));
        $this->assertTrue($method->invoke($controller, '/backdrops/agak_laen_bg.jpg'));
        $this->assertTrue($method->invoke($controller, 'https://image.tmdb.org/t/p/w500/abc.jpg'));

        $this->assertFalse($method->invoke($controller, '../../.env'));
        $this->assertFalse($method->invoke($controller, '/posters/../.env'));
        $this->assertFalse($method->invoke($controller, 'javascript:alert(1)'));
        $this->assertFalse($method->invoke($controller, 'http://evil-tracker.example.com/pixel.jpg'));
    }

    public function testPostgreSqlTypeCastingHelpers(): void
    {
        $toBool  = new ReflectionMethod(BaseApiController::class, 'toBool');
        $toList  = new ReflectionMethod(BaseApiController::class, 'toList');
        $toFloat = new ReflectionMethod(BaseApiController::class, 'toFloat');

        $this->assertTrue($toBool->invoke(null, 't'));
        $this->assertTrue($toBool->invoke(null, true));
        $this->assertFalse($toBool->invoke(null, 'f'));
        $this->assertFalse($toBool->invoke(null, false));

        $this->assertSame(['Action', 'Sci-Fi', 'Drama'], $toList->invoke(null, 'Action, Sci-Fi, Drama'));
        $this->assertSame([], $toList->invoke(null, ''));
        $this->assertSame(45000.0, $toFloat->invoke(null, '45000.00'));
    }

    public function testSecurityHeadersFilterAttachesDefensiveHeaders(): void
    {
        $filter   = new SecurityHeadersFilter();
        $request  = Services::request();
        $response = Services::response();

        $filter->after($request, $response);

        $this->assertSame('nosniff', $response->getHeaderLine('X-Content-Type-Options'));
        $this->assertSame('SAMEORIGIN', $response->getHeaderLine('X-Frame-Options'));
        $this->assertSame('strict-origin-when-cross-origin', $response->getHeaderLine('Referrer-Policy'));
    }
}
