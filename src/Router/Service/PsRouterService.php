<?php

declare(strict_types=1);

namespace MyParcelNL\PrestaShop\Router\Service;

use Context;
use Link;
use MyParcelNL\Pdk\Base\Repository\Repository;
use MyParcelNL\Pdk\Facade\Pdk;
use MyParcelNL\Pdk\Storage\Contract\StorageInterface;
use MyParcelNL\PrestaShop\Router\Contract\PsRouterServiceInterface;
use MyParcelNL\Sdk\Support\Str;
use Symfony\Component\Config\FileLocator;
use Symfony\Component\Routing\Loader\YamlFileLoader;
use Symfony\Component\Routing\Router;

final class PsRouterService extends Repository implements PsRouterServiceInterface
{
    private Router $router;

    /**
     * @param  \MyParcelNL\Pdk\Storage\Contract\StorageInterface $storage
     *
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     */
    public function __construct(StorageInterface $storage)
    {
        parent::__construct($storage);
        $this->router = $this->getRouter();
    }

    /**
     * @param  string $route
     *
     * @return string
     */
    public function getBaseUrl(string $route): string
    {
        return Str::before($this->generateRouteCached($route), '?');
    }

    /**
     * @param  string $route
     *
     * @return string
     */
    public function getRouteToken(string $route): string
    {
        return $this->getRouteParameters($route)['_token'] ?? '';
    }

    /**
     * @param  string $route
     *
     * @return array<string, string>
     */
    public function getRouteParameters(string $route): array
    {
        $query = [];

        parse_str(parse_url($this->generateRouteCached($route), PHP_URL_QUERY) ?? '', $query);

        return $query;
    }

    /**
     * @param  string $route
     *
     * @return string
     */
    private function generateRoute(string $route): string
    {
        // The frontend endpoint is a module front controller, not a Symfony route.
        // Link::getModuleLink() is the only reliable way to resolve it on any PS
        // installation regardless of URL-rewriting or nginx configuration.
        if (Pdk::get('routeNameFrontend') === $route) {
            /** @var Link $link */
            $link = Context::getContext()->link;

            return $link->getModuleLink('myparcelnl', 'frontend');
        }

        return $this->router->generate($route);
    }

    /**
     * @param  string $route
     *
     * @return string
     */
    private function generateRouteCached(string $route): string
    {
        return $this->retrieve("route_$route", function () use ($route) {
            return $this->generateRoute($route);
        });
    }

    /**
     * @return \Symfony\Component\Routing\Router
     * @throws \Psr\Container\ContainerExceptionInterface
     * @throws \Psr\Container\NotFoundExceptionInterface
     */
    private function getRouter(): Router
    {
        /** @var \Psr\Container\ContainerInterface $container */
        $container = Pdk::get('ps.container');

        if ($this->isCheckoutPage()) {
            $routesDirectory = _PS_ROOT_DIR_ . '/modules/myparcelnl/config';
            $locator         = new FileLocator([$routesDirectory]);
            $loader          = new YamlFileLoader($locator);

            return new Router($loader, 'routes.yml');
        }

        return $container->get('prestashop.router');
    }

    /**
     * @return bool
     */
    private function isCheckoutPage(): bool
    {
        return 'order' === (Context::getContext()->controller->php_self ?? null);
    }
}
