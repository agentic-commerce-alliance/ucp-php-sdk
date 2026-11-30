<?php

declare(strict_types=1);

namespace Ucp\Sdk\Tests\Support;

use Opis\JsonSchema\Errors\ErrorFormatter;
use Opis\JsonSchema\Validator;

/**
 * Validates a wire payload against the pinned upstream schema of one protocol version, so golden
 * fixture tests check our output against the published contract rather than against our own
 * decoder. The pinned tree is the primary source; its `$id`s live under https://ucp.dev/schemas/
 * and are mapped onto `resources/schema/pinned/<version>/schemas/` here.
 *
 * Directional annotations (`ucp_request`) are not applied: Opis ignores the unknown keyword, so a
 * schema validates the full response shape. Request-side visibility needs `ucp-schema resolve`.
 */
final class PinnedSchema
{
    /** @var array<string, Validator> */
    private static array $validators = [];

    /**
     * @param string $schema path below `schemas/`, e.g. `shopping/cart.json`
     *
     * @return list<string> one `pointer: message` line per violation, empty when valid
     */
    public static function violations(string $version, string $schema, string $json): array
    {
        $result = self::validator($version)->validate(json_decode($json, false, 512, \JSON_THROW_ON_ERROR), 'https://ucp.dev/schemas/' . $schema);
        $error = $result->error();

        if ($error === null) {
            return [];
        }

        $lines = [];

        foreach ((new ErrorFormatter())->format($error, true) as $pointer => $messages) {
            foreach ((array) $messages as $message) {
                $lines[] = $pointer . ': ' . (is_string($message) ? $message : json_encode($message));
            }
        }

        return $lines;
    }

    private static function validator(string $version): Validator
    {
        if (!isset(self::$validators[$version])) {
            $directory = \dirname(__DIR__, 2) . '/resources/schema/pinned/' . $version . '/schemas/';

            if (!is_dir($directory)) {
                throw new \InvalidArgumentException(sprintf('No pinned schemas for version "%s".', $version));
            }

            $validator = new Validator();
            $validator->setMaxErrors(20);
            $validator->parser()->setDefaultDraftVersion('2020-12');
            $validator->resolver()?->registerPrefix('https://ucp.dev/schemas/', $directory);
            self::$validators[$version] = $validator;
        }

        return self::$validators[$version];
    }
}
