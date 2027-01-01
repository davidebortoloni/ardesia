<?php

declare(strict_types=1);

namespace Ardesia\Foundation;

use Ardesia\Config\ConfigException;
use Ardesia\Config\Env;
use Ardesia\Console\Kernel as ConsoleKernel;
use Ardesia\Container\Container;
use Ardesia\Events\Listeners;
use Ardesia\Http\Kernel;
use Ardesia\Http\Middleware\Configured;
use Ardesia\Http\Middleware\Middleware;
use Ardesia\Log\LogConfig;
use Ardesia\Routing\RouteCollection;
use Ardesia\Routing\Router;
use Ardesia\Schedule\Schedule;
use Closure;
use LogicException;

final class ApplicationBuilder
{
    /** @var list<Closure(Router): void> */
    private array $routes = [];

    /** @var list<class-string<Middleware>|Configured> */
    private array $middleware = [];

    /** @var list<Module> */
    private array $modules = [];

    /** @var list<Closure(ExceptionHandler): void> */
    private array $exceptions = [];

    /** @var list<object> */
    private array $configuration = [];

    /** @var list<class-string> */
    private array $commands = [];

    /** @var list<class-string> */
    private array $listeners = [];

    /** @var list<Closure(Schedule): void> */
    private array $schedules = [];

    private ?Env $env = null;

    public function __construct(private readonly Paths $paths)
    {
    }

    /**
     * @param string|Closure(Router): void $routes the function that adds them, or the file that returns it, as in routes/web.php
     * @param class-string<Middleware>|Configured ...$middleware for these routes only
     */
    public function routes(string|Closure $routes, string|Configured ...$middleware): self
    {
        if (is_string($routes)) {
            $file = $this->paths->to($routes);
            $routes = require $file;
            $routes instanceof Closure || throw new LogicException("{$file} must return a function that takes the router.");
        }

        /** @var Closure(Router): void $routes */
        $this->routes[] = $middleware === [] ? $routes : static fn (Router $route) => $route->middleware(...$middleware)->group($routes);

        return $this;
    }

    /** @param class-string<Middleware>|Configured ...$middleware */
    public function middleware(string|Configured ...$middleware): self
    {
        $this->middleware = [...$this->middleware, ...array_values($middleware)];

        return $this;
    }

    /** @param class-string ...$commands */
    public function commands(string ...$commands): self
    {
        $this->commands = [...$this->commands, ...array_values($commands)];

        return $this;
    }

    /** @param class-string ...$listeners each one is connected to the event its handle() method asks for */
    public function listeners(string ...$listeners): self
    {
        $this->listeners = [...$this->listeners, ...array_values($listeners)];

        return $this;
    }

    /** @param Closure(Schedule): void $schedule */
    public function schedule(Closure $schedule): self
    {
        $this->schedules[] = $schedule;

        return $this;
    }

    public function modules(Module ...$modules): self
    {
        $this->modules = [...$this->modules, ...array_values($modules)];

        return $this;
    }

    /** @param Closure(ExceptionHandler): void $configure */
    public function exceptions(Closure $configure): self
    {
        $this->exceptions[] = $configure;

        return $this;
    }

    /** Use this environment instead of reading .env, as tests do. */
    public function env(Env $env): self
    {
        $this->env = $env;

        return $this;
    }

    /** Configuration objects that win over the ones in config/. */
    public function config(object ...$configuration): self
    {
        $this->configuration = [...$this->configuration, ...array_values($configuration)];

        return $this;
    }

    public function create(): Application
    {
        $container = new Container();
        $container->instance(Paths::class, $this->paths);
        $env = $this->env ?? Env::load($this->paths->to('.env'));
        $container->instance(Env::class, $env);
        $routes = new RouteCollection();
        $container->instance(RouteCollection::class, $routes);
        new CoreModule()->register($container);

        foreach ([AppConfig::fromEnv($env), LogConfig::fromEnv($env), ...$this->configFiles($env), ...$this->configuration] as $config) {
            $container->instance($config::class, $config);
        }

        date_default_timezone_set($container->make(AppConfig::class)->timezone);

        foreach ($this->modules as $module) {
            $module->register($container);
        }

        foreach ($this->routes as $register) {
            $register(new Router($routes));
        }

        $exceptions = $container->make(ExceptionHandler::class);

        foreach ($this->exceptions as $configure) {
            $configure($exceptions);
        }

        $container->make(ConsoleKernel::class)->add(...$this->commands);
        $container->make(Listeners::class)->add(...$this->listeners);
        $container->singleton(Schedule::class, function (): Schedule {
            $schedule = new Schedule();

            foreach ($this->schedules as $configure) {
                $configure($schedule);
            }

            return $schedule;
        });
        $application = new Application($container, new Kernel($container, $routes, $exceptions, $this->middleware));
        $container->instance(Application::class, $application);

        return $application;
    }

    /** @return list<object> */
    private function configFiles(Env $env): array
    {
        $objects = [];

        foreach (glob($this->paths->to('config/*.php')) ?: [] as $file) {
            $factory = require $file;
            $config = $factory instanceof Closure ? $factory($env) : null;
            $objects[] = is_object($config) ? $config : throw ConfigException::notAConfigFile($file);
        }

        return $objects;
    }
}
