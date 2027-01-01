<?php

declare(strict_types=1);

namespace App\Tests\Support;

use GraphQL\Language\AST\DirectiveNode;
use GraphQL\Language\AST\FieldDefinitionNode;
use GraphQL\Language\AST\IntValueNode;
use GraphQL\Language\AST\ListTypeNode;
use GraphQL\Language\AST\NamedTypeNode;
use GraphQL\Language\AST\Node;
use GraphQL\Language\AST\NonNullTypeNode;
use GraphQL\Language\AST\ObjectTypeDefinitionNode;
use GraphQL\Language\Parser;
use LogicException;

use function Safe\file_get_contents;

/** Queries that ask for everything the public schema has, and what they cost the gateway. */
final readonly class WholeSchema
{
    /** @param array<string, array<string, array{type: string, isList: bool, size: int}>> $types fields by type */
    private function __construct(private array $types)
    {
    }

    public static function ofPublic(): self
    {
        $types = [];
        $document = Parser::parse(file_get_contents(dirname(__DIR__, 2) . '/schema/public.graphql'));
        foreach ($document->definitions as $definition) {
            if ($definition instanceof ObjectTypeDefinitionNode) {
                foreach ($definition->fields as $field) {
                    $types[$definition->name->value][$field->name->value] = self::field($field);
                }
            }
        }

        return new self($types);
    }

    /** All fields of a type, and all fields of theirs: `{ slug cover { small large } }`. */
    public function selection(string $type): string
    {
        $fields = [];
        foreach ($this->fields($type) as $name => $field) {
            $fields[] = $name . (isset($this->types[$field['type']]) ? ' ' . $this->selection($field['type']) : '');
        }

        return '{ ' . implode(' ', $fields) . ' }';
    }

    /** By the gateway's rule: each object is 1, one in a list as many times as the list is thought to be long. */
    public function costOf(string $type): int
    {
        $cost = 1;
        foreach ($this->fields($type) as $field) {
            if (isset($this->types[$field['type']])) {
                $cost += $field['size'] * $this->costOf($field['type']);
            }
        }

        return $cost;
    }

    /** @return list<string> the lists of objects the gateway does not know the length of */
    public function listsWithoutASize(): array
    {
        $lists = [];
        foreach ($this->types as $type => $fields) {
            foreach ($fields as $name => $field) {
                if ($field['isList'] && $field['size'] === 0) {
                    $lists[] = "$type.$name";
                }
            }
        }

        return $lists;
    }

    public function sizeOf(string $type, string $field): int
    {
        return $this->fields($type)[$field]['size'] ?? throw new LogicException("There is no $type.$field");
    }

    /** @return array<string, array{type: string, isList: bool, size: int}> */
    private function fields(string $type): array
    {
        return $this->types[$type] ?? throw new LogicException("There is no type $type");
    }

    /** @return array{type: string, isList: bool, size: int} */
    private static function field(FieldDefinitionNode $field): array
    {
        [$type, $isList] = self::read($field->type);
        $size = $isList ? 0 : 1;
        foreach ($field->directives as $directive) {
            $size = self::sizeIn($directive) ?? $size;
        }

        return ['type' => $type, 'isList' => $isList, 'size' => $size];
    }

    /** @return array{string, bool} its name, and whether it is a list of them */
    private static function read(Node $type): array
    {
        return match (true) {
            $type instanceof NamedTypeNode => [$type->name->value, false],
            $type instanceof NonNullTypeNode => self::read($type->type),
            $type instanceof ListTypeNode => [self::read($type->type)[0], true],
            default => throw new LogicException('A type of no known kind'),
        };
    }

    private static function sizeIn(DirectiveNode $directive): ?int
    {
        $value = $directive->name->value === 'listSize' ? ($directive->arguments[0] ?? null)?->value : null;

        return $value instanceof IntValueNode ? (int) $value->value : null;
    }
}
