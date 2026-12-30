<?php

declare(strict_types=1);

namespace Yiisoft\Aliases;

use InvalidArgumentException;

use function array_filter;
use function array_key_exists;
use function array_slice;
use function count;
use function explode;
use function implode;
use function is_array;
use function is_string;
use function max;
use function strlen;
use function substr_count;

final class Aliases
{
    /**
     * @var array<string, string|array<string, string>>
     */
    private array $aliases = [];

    /**
     * @var int Number of parts separated by "/" in the longest registered alias.
     */
    private int $maxAliasParts = 0;

    /**
     * @param array<string, string> $config
     *
     * @throws InvalidArgumentException If `$path` is an invalid alias.
     *
     * @see Aliases::set()
     * @see Aliases::get()
     */
    public function __construct(array $config = [])
    {
        foreach ($config as $alias => $path) {
            $this->set($alias, $path);
        }
    }

    /**
     * Registers a path alias.
     *
     * A path alias is a short name representing a long path (a file path, a URL, etc.)
     *
     * For example, `@vendor` may store path to `vendor` directory.
     *
     * A path alias must start with the character '@' so that it can be easily differentiated
     * from non-alias paths.
     *
     * Note that this method does not check if the given path exists or not. All it does is
     * to associate the alias with the path.
     *
     * Any trailing '/' and '\' characters in the given path will be trimmed.
     *
     * @param string $alias the alias name (e.g. "@vendor"). It must start with a '@' character.
     * It may contain the forward slash '/' which serves as boundary character when performing
     * alias translation by {@see Aliases::get()}.
     * @param string $path the path corresponding to the alias.
     * Trailing '/' and '\' characters will be trimmed. This can be
     *
     * - a directory or a file path (e.g. `/tmp`, `/tmp/main.txt`)
     * - a URL (e.g. `https://www.yiiframework.com`)
     * - a path alias (e.g. `@vendor/yiisoft`). It will be resolved on {@see Aliases::get()} call.
     *
     * @see Aliases::get()
     */
    public function set(string $alias, string $path): void
    {
        if (!$this->isAlias($alias)) {
            $alias = '@' . $alias;
        }
        $pos = strpos($alias, '/');
        /** @var string $root */
        $root = $pos === false ? $alias : substr($alias, 0, $pos);

        $this->maxAliasParts = max($this->maxAliasParts, substr_count($alias, '/') + 1);

        $path = rtrim($path, '\\/');
        if (!array_key_exists($root, $this->aliases)) {
            if ($pos === false) {
                $this->aliases[$root] = $path;
            } else {
                $this->aliases[$root] = [$alias => $path];
            }
        } elseif (is_string($this->aliases[$root])) {
            if ($pos === false) {
                $this->aliases[$root] = $path;
            } else {
                $this->aliases[$root] = [
                    $alias => $path,
                    $root => $this->aliases[$root],
                ];
            }
        } else {
            $this->aliases[$root][$alias] = $path;
            krsort($this->aliases[$root]);
        }
    }

    /**
     * Remove alias.
     *
     * @param string $alias Alias to be removed.
     */
    public function remove(string $alias): void
    {
        if (!$this->isAlias($alias)) {
            $alias = '@' . $alias;
        }
        $pos = strpos($alias, '/');
        $root = $pos === false ? $alias : substr($alias, 0, $pos);

        if (array_key_exists($root, $this->aliases)) {
            if (is_array($this->aliases[$root])) {
                unset($this->aliases[$root][$alias]);
            } elseif ($pos === false) {
                unset($this->aliases[$root]);
            }
        }
    }

    /**
     * Translates a path alias into an actual path.
     *
     * The translation is done according to the following procedure:
     *
     * 1. If the given alias does not start with '@', it is returned back without change;
     * 2. Otherwise, look for the longest registered alias that matches the beginning part
     *    of the given alias. If it exists, replace the matching part of the given alias with
     *    the corresponding registered path.
     * 3. Throw an exception if path alias cannot be resolved.
     *
     * For example, if '@vendor' is registered as the alias to the vendor directory,
     * say '/path/to/vendor'. The alias '@vendor/yiisoft' would then be translated into '/path/to/vendor/yiisoft'.
     *
     * If you have registered two aliases '@foo' and '@foo/bar'. Then translating '@foo/bar/config'
     * would replace the part '@foo/bar' (instead of '@foo') with the corresponding registered path.
     * This is because the longest alias takes precedence.
     *
     * However, if the alias to be translated is '@foo/barbar/config', then '@foo' will be replaced
     * instead of '@foo/bar', because '/' serves as the boundary character.
     *
     * Note, this method does not check if the returned path exists or not.
     *
     * @param string $alias The alias to be translated.
     *
     * @throws InvalidArgumentException If the root alias is not previously registered or a circular reference is detected.
     *
     * @return string The path corresponding to the alias.
     *
     * @see Aliases::set()
     */
    public function get(string $alias): string
    {
        return $this->resolve($alias, []);
    }

    /**
     * Bulk translates path aliases into actual paths.
     *
     * @param string[] $aliases Aliases to be translated.
     *
     * @throws InvalidArgumentException If the root alias was not previously registered or a circular reference is detected.
     *
     * @return string[] The paths corresponding to the aliases.
     */
    public function getArray(array $aliases): array
    {
        return array_map(
            fn(string $alias) => $this->get($alias),
            $aliases,
        );
    }

    /**
     * Returns all path aliases translated into an actual paths.
     *
     * @throws InvalidArgumentException If a circular reference is detected.
     *
     * @return array<string, string> Actual paths indexed by alias name.
     */
    public function getAll(): array
    {
        $result = [];
        foreach ($this->aliases as $name => $path) {
            if (is_array($path)) {
                foreach ($path as $innerName => $innerPath) {
                    $result[$innerName] = $innerPath;
                }
            } else {
                $result[$name] = $this->get($path);
            }
        }

        return $result;
    }

    /**
     * @param array<string, int> $visited See {@see Aliases::checkCircularReference()}.
     */
    private function resolve(string $alias, array $visited): string
    {
        if (!$this->isAlias($alias)) {
            return $alias;
        }

        $foundAlias = $this->findAlias($alias, $visited);

        if ($foundAlias === null) {
            throw new InvalidArgumentException("Invalid path alias: $alias");
        }

        $foundSubAlias = $this->findAlias($foundAlias, $visited);
        if ($foundSubAlias === null) {
            return $foundAlias;
        }

        return $this->resolve($foundSubAlias, $visited);
    }

    /**
     * @param array<string, int> $visited See {@see Aliases::checkCircularReference()}.
     */
    private function findAlias(string $alias, array &$visited): ?string
    {
        $pos = strpos($alias, '/');
        $root = $pos === false ? $alias : substr($alias, 0, $pos);

        if (array_key_exists($root, $this->aliases)) {
            $this->checkCircularReference($alias, $visited);

            if (is_string($this->aliases[$root])) {
                return $pos === false ? $this->aliases[$root] : $this->aliases[$root] . substr($alias, $pos);
            }

            foreach ($this->aliases[$root] as $name => $path) {
                if (strpos($alias . '/', $name . '/') === 0) {
                    return $path . substr($alias, strlen($name));
                }
            }
        }

        return null;
    }

    /**
     * Checks that resolving does not return to the state it has already been in.
     *
     * Only the first {@see Aliases::$maxAliasParts} parts of a path affect which registered alias is applied to it. So
     * if they are the same again, and the path has not been shorter in between, the same replacements will repeat
     * forever. Comparing whole paths is not enough, because with `@a` => `@a/b` the path is different every time.
     *
     * @param array<string, int> $visited Number of parts in the paths being resolved, indexed by the first parts of
     * these paths.
     *
     * @throws InvalidArgumentException If a circular reference is detected.
     */
    private function checkCircularReference(string $path, array &$visited): void
    {
        $parts = explode('/', $path);
        $count = count($parts);
        $firstParts = implode('/', array_slice($parts, 0, $this->maxAliasParts));

        $visited = array_filter($visited, static fn(int $visitedCount): bool => $visitedCount <= $count);

        if (isset($visited[$firstParts])) {
            throw new InvalidArgumentException("Circular reference to path alias \"$firstParts\" detected.");
        }

        $visited[$firstParts] = $count;
    }

    private function isAlias(string $alias): bool
    {
        return !strncmp($alias, '@', 1);
    }
}
