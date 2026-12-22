<?php
declare(strict_types=1);

namespace App\Test\Support;

use Cake\TestSuite\TestCase;
use DateTimeImmutable;
use DateTimeInterface;
use JsonException;
use RuntimeException;

final class OpenApiContract
{
    /**
     * @var array<string, mixed>
     */
    private array $document;

    /**
     * @return self
     */
    public static function load(): self
    {
        $contents = file_get_contents(ROOT . DS . 'docs' . DS . 'openapi.json');
        if ($contents === false) {
            throw new RuntimeException('The OpenAPI document could not be read.');
        }

        try {
            $document = json_decode(
                $contents,
                true,
                flags: JSON_THROW_ON_ERROR,
            );
        } catch (JsonException $exception) {
            throw new RuntimeException(
                'The OpenAPI document is not valid JSON.',
                previous: $exception,
            );
        }
        if (!is_array($document)) {
            throw new RuntimeException('The OpenAPI document is not an object.');
        }

        return new self($document);
    }

    /**
     * @param array<string, mixed> $document OpenAPI document.
     */
    private function __construct(array $document)
    {
        $this->document = $document;
    }

    /**
     * @return array<string, mixed>
     */
    public function document(): array
    {
        return $this->document;
    }

    /**
     * @param \Cake\TestSuite\TestCase $test Test case.
     * @param string $path API path.
     * @param string $method HTTP method.
     * @param array<string, mixed> $body Request body.
     * @return void
     */
    public function assertRequest(
        TestCase $test,
        string $path,
        string $method,
        array $body,
    ): void {
        $operation = $this->operation($path, $method);
        $schema = $operation['requestBody']['content']['application/json']['schema'] ?? null;
        if (!is_array($schema)) {
            $test->fail("No JSON request schema exists for {$method} {$path}.");
        }

        $test->assertSame(
            [],
            $this->validate($body, $schema, '$'),
            "Request for {$method} {$path} does not match its OpenAPI schema.",
        );
    }

    /**
     * @param \Cake\TestSuite\TestCase $test Test case.
     * @param string $path API path.
     * @param string $method HTTP method.
     * @param array<string, mixed> $body Invalid request body.
     * @return void
     */
    public function assertInvalidRequest(
        TestCase $test,
        string $path,
        string $method,
        array $body,
    ): void {
        $operation = $this->operation($path, $method);
        $schema = $operation['requestBody']['content']['application/json']['schema'] ?? null;
        if (!is_array($schema)) {
            $test->fail("No JSON request schema exists for {$method} {$path}.");
        }

        $test->assertNotSame(
            [],
            $this->validate($body, $schema, '$'),
            "Request for {$method} {$path} unexpectedly matches its OpenAPI schema.",
        );
    }

    /**
     * @param \Cake\TestSuite\TestCase $test Test case.
     * @param string $path API path.
     * @param string $method HTTP method.
     * @param int $status Response status.
     * @param string $contentType Response content type.
     * @param string $body Response body.
     * @return void
     */
    public function assertResponse(
        TestCase $test,
        string $path,
        string $method,
        int $status,
        string $contentType,
        string $body,
    ): void {
        $operation = $this->operation($path, $method);
        $response = $operation['responses'][(string)$status] ?? null;
        $test->assertIsArray(
            $response,
            "OpenAPI does not document status {$status} for {$method} {$path}.",
        );
        $response = $this->resolve($response);
        $content = $response['content'] ?? null;
        if ($body === '') {
            $test->assertNull(
                $content,
                "OpenAPI declares content for an empty {$status} response.",
            );

            return;
        }

        $test->assertIsArray($content);
        $mediaType = explode(';', $contentType, 2)[0];
        $schema = $content[$mediaType]['schema'] ?? null;
        $test->assertIsArray(
            $schema,
            "OpenAPI does not declare {$mediaType} for {$method} {$path}.",
        );
        try {
            $decoded = json_decode($body, true, flags: JSON_THROW_ON_ERROR);
        } catch (JsonException $exception) {
            $test->fail('The response body is not valid JSON: ' . $exception->getMessage());
        }

        $test->assertSame(
            [],
            $this->validate($decoded, $schema, '$'),
            "Response for {$method} {$path} does not match its OpenAPI schema.",
        );
    }

    /**
     * @return array<string, mixed>
     */
    private function operation(string $path, string $method): array
    {
        $operation = $this->document['paths'][$path][strtolower($method)] ?? null;
        if (!is_array($operation)) {
            throw new RuntimeException("No OpenAPI operation exists for {$method} {$path}.");
        }

        return $operation;
    }

    /**
     * @param mixed $value Value to validate.
     * @param array<string, mixed> $schema JSON schema.
     * @param string $location Value location.
     * @return list<string>
     */
    private function validate(mixed $value, array $schema, string $location): array
    {
        $schema = $this->resolve($schema);
        if (isset($schema['allOf']) && is_array($schema['allOf'])) {
            $errors = [];
            foreach ($schema['allOf'] as $part) {
                if (is_array($part)) {
                    $errors = array_merge(
                        $errors,
                        $this->validate($value, $part, $location),
                    );
                }
            }

            return $errors;
        }
        if (isset($schema['oneOf']) && is_array($schema['oneOf'])) {
            $valid = 0;
            foreach ($schema['oneOf'] as $part) {
                if (
                    is_array($part)
                    && $this->validate($value, $part, $location) === []
                ) {
                    $valid++;
                }
            }

            return $valid === 1 ? [] : ["{$location} does not match exactly one schema"];
        }

        $errors = [];
        $type = $schema['type'] ?? null;
        $types = is_array($type) ? $type : ($type === null ? [] : [$type]);
        if ($types !== [] && !$this->matchesAnyType($value, $types)) {
            $errors[] = "{$location} has type " . get_debug_type($value)
                . ', expected ' . implode('|', $types);

            return $errors;
        }
        if (array_key_exists('const', $schema) && $value !== $schema['const']) {
            $errors[] = "{$location} does not equal its required value";
        }
        if (isset($schema['enum']) && !in_array($value, $schema['enum'], true)) {
            $errors[] = "{$location} is not in the allowed values";
        }
        if (is_int($value) || is_float($value)) {
            if (isset($schema['minimum']) && $value < $schema['minimum']) {
                $errors[] = "{$location} is below the minimum";
            }
            if (isset($schema['maximum']) && $value > $schema['maximum']) {
                $errors[] = "{$location} is above the maximum";
            }
        }
        if (is_string($value)) {
            $length = mb_strlen($value);
            if (isset($schema['minLength']) && $length < $schema['minLength']) {
                $errors[] = "{$location} is shorter than the minimum";
            }
            if (isset($schema['maxLength']) && $length > $schema['maxLength']) {
                $errors[] = "{$location} is longer than the maximum";
            }
            if (
                ($schema['format'] ?? null) === 'date-time'
                && !DateTimeImmutable::createFromFormat(DateTimeInterface::ATOM, $value)
            ) {
                $errors[] = "{$location} is not an RFC 3339 date-time";
            }
            if (
                ($schema['format'] ?? null) === 'uri'
                && filter_var($value, FILTER_VALIDATE_URL) === false
            ) {
                $errors[] = "{$location} is not a URI";
            }
            if (
                ($schema['format'] ?? null) === 'email'
                && filter_var($value, FILTER_VALIDATE_EMAIL) === false
            ) {
                $errors[] = "{$location} is not an email address";
            }
        }

        if (is_array($value) && array_is_list($value)) {
            if (isset($schema['minItems']) && count($value) < $schema['minItems']) {
                $errors[] = "{$location} has too few items";
            }
            if (isset($schema['maxItems']) && count($value) > $schema['maxItems']) {
                $errors[] = "{$location} has too many items";
            }
            if (isset($schema['items']) && is_array($schema['items'])) {
                foreach ($value as $index => $item) {
                    $errors = array_merge(
                        $errors,
                        $this->validate($item, $schema['items'], "{$location}[{$index}]"),
                    );
                }
            }

            return $errors;
        }

        if (is_array($value)) {
            $properties = is_array($schema['properties'] ?? null)
                ? $schema['properties']
                : [];
            foreach (($schema['required'] ?? []) as $required) {
                if (!array_key_exists($required, $value)) {
                    $errors[] = "{$location}.{$required} is required";
                }
            }
            if (isset($schema['minProperties']) && count($value) < $schema['minProperties']) {
                $errors[] = "{$location} has too few properties";
            }
            foreach ($value as $name => $property) {
                if (isset($properties[$name]) && is_array($properties[$name])) {
                    $errors = array_merge(
                        $errors,
                        $this->validate(
                            $property,
                            $properties[$name],
                            "{$location}.{$name}",
                        ),
                    );
                } elseif (($schema['additionalProperties'] ?? true) === false) {
                    $errors[] = "{$location}.{$name} is not allowed";
                }
            }
        }

        return $errors;
    }

    /**
     * @param list<mixed> $types Allowed types.
     */
    private function matchesAnyType(mixed $value, array $types): bool
    {
        foreach ($types as $type) {
            $matches = match ($type) {
                'null' => $value === null,
                'boolean' => is_bool($value),
                'integer' => is_int($value),
                'number' => is_int($value) || is_float($value),
                'string' => is_string($value),
                'array' => is_array($value) && array_is_list($value),
                'object' => is_array($value) && !array_is_list($value),
                default => false,
            };
            if ($matches) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param array<string, mixed> $schema Schema or reference.
     * @return array<string, mixed>
     */
    private function resolve(array $schema): array
    {
        $reference = $schema['$ref'] ?? null;
        if (!is_string($reference)) {
            return $schema;
        }
        if (!str_starts_with($reference, '#/')) {
            throw new RuntimeException("Unsupported OpenAPI reference: {$reference}");
        }

        $resolved = $this->document;
        foreach (explode('/', substr($reference, 2)) as $key) {
            if (!is_array($resolved) || !array_key_exists($key, $resolved)) {
                throw new RuntimeException("Invalid OpenAPI reference: {$reference}");
            }
            $resolved = $resolved[$key];
        }
        if (!is_array($resolved)) {
            throw new RuntimeException("OpenAPI reference is not an object: {$reference}");
        }

        return $resolved;
    }
}
