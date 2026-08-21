<?php

namespace App\Core;

use RecursiveIteratorIterator;
use RecursiveDirectoryIterator;

class App
{
    protected $router;
    protected $container;

    public function __construct(Container $container, Router $router)
    {
        $this->container = $container;
        $this->router = $router;
    }

    /**
     * Start the site
     */
    public function run(): void
    {
        $this->registerRoutes();
        $this->router->run();
    }

    /**
     * Register the application routes
     *
     * The registered routes are cached to a file so that they don't have to
     * be re-registered on every request. The cache is invalidated whenever
     * the contents of the route files change.
     */
    protected function registerRoutes()
    {
        $cacheFile = __DIR__ . '/../../storage/routes.cache.php';
        $signature = $this->routesSignature();

        if (file_exists($cacheFile)) {
            $cached = require $cacheFile;
            if (is_array($cached) && ($cached['signature'] ?? null) === $signature) {
                foreach ($cached['routes'] as $method => $uris) {
                    foreach ($uris as $uri => $callback) {
                        $this->router->register($method, $uri, $callback);
                    }
                }
                return;
            }
        }

        $iterator = new RecursiveDirectoryIterator(__DIR__ . '/../../routes');
        foreach (new RecursiveIteratorIterator($iterator) as $filename) {
            if (strpos($filename, '.php') !== false) {
                require_once $filename;
            }
        }

        $this->writeRoutesCache($cacheFile, $signature);
    }

    /**
     * Write the registered routes to the routes cache file
     */
    protected function writeRoutesCache(string $cacheFile, string $signature)
    {
        if (!is_dir(dirname($cacheFile))) {
            mkdir(dirname($cacheFile), 0777, true);
        }

        $data = [
            'signature' => $signature,
            'routes'    => $this->router->getRoutes(),
        ];

        try {
            $serialized = @serialize($data);
        } catch (\Throwable $e) {
            $serialized = false;
        }

        if (!is_string($serialized)) {
            return;
        }

        file_put_contents(
            $cacheFile,
            "<?php return unserialize(" . var_export($serialized, true) . ");\n"
        );
    }

    /**
     * A unique signature of the route files, used to invalidate the routes cache
     */
    protected function routesSignature(): string
    {
        $contents = '';
        $iterator = new RecursiveDirectoryIterator(__DIR__ . '/../../routes');
        foreach (new RecursiveIteratorIterator($iterator) as $filename) {
            if (strpos($filename, '.php') !== false) {
                $contents .= file_get_contents($filename);
            }
        }

        return hash('sha256', $contents);
    }

    /**
     * Establish any container class bindings for the application
     */
    public function containerSetup(): self
    {
        $this->container->setOnce(Config::class, function ($container) {
            return new Config($_ENV);
        });
        $this->container->setOnce(Session::class, function ($container) {
            return new Session();
        });
        $this->container->setOnce(Request::class, function ($container) {
            return new Request();
        });
        /* $this->container->setOnce(DB::class, function ($container) {
            $dbConfig = config('database', 'main');
            return new DB(
                $dbConfig['name'],
                $dbConfig['username'],
                $dbConfig['password'],
                $dbConfig['host'],
            );
        }); */

        return $this;
    }
}
