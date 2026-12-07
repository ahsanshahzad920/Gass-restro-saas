<?php

declare(strict_types=1);

namespace App\Support\Assistant\Tools;

use Illuminate\Support\Facades\Validator;
use Throwable;

/**
 * The fixed list of tools offered to the model. A call to any other name, or with input that fails
 * validation, returns an error result to the model instead of running anything.
 */
final class ToolRegistry
{
    /** @var array<string, AssistantTool> */
    private array $tools = [];

    /** @param iterable<AssistantTool> $tools */
    public function __construct(iterable $tools = [])
    {
        foreach ($tools as $tool) {
            $this->tools[$tool->name()] = $tool;
        }
    }

    /** @return list<array<string, mixed>> wire-format tool definitions, in a stable order for prompt caching */
    public function definitions(): array
    {
        $tools = $this->tools;
        ksort($tools);

        return array_values(array_map(fn (AssistantTool $t): array => [
            'name' => $t->name(),
            'description' => $t->description(),
            'input_schema' => $t->inputSchema(),
            'strict' => true,
        ], $tools));
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array{content: string, is_error: bool}
     */
    public function call(string $name, array $input, ToolContext $context): array
    {
        $tool = $this->tools[$name] ?? null;
        if ($tool === null) {
            return $this->error('Unknown tool.');
        }

        $validator = Validator::make($input, $tool->rules());
        if ($validator->fails()) {
            return $this->error('Invalid input: '.implode(' ', $validator->errors()->all()));
        }

        try {
            return ['content' => (string) json_encode($tool->run($validator->validated(), $context), JSON_UNESCAPED_UNICODE), 'is_error' => false];
        } catch (ToolError $e) {
            return $this->error($e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->error('This action failed. Apologise and offer to try again or to contact the restaurant.');
        }
    }

    /** @return array{content: string, is_error: bool} */
    private function error(string $message): array
    {
        return ['content' => $message, 'is_error' => true];
    }
}
