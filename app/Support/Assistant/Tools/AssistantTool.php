<?php

declare(strict_types=1);

namespace App\Support\Assistant\Tools;

/**
 * A server-side operation the model may request. Tools run inside the active restaurant's tenancy,
 * receive only validated input, and never take a restaurant or customer id from the model.
 */
interface AssistantTool
{
    public function name(): string;

    public function description(): string;

    /** @return array<string, mixed> JSON schema (strict: additionalProperties false, every property required) */
    public function inputSchema(): array;

    /** @return array<string, list<mixed>|string> Laravel validation rules for the input */
    public function rules(): array;

    /**
     * @param  array<string, mixed>  $input  validated
     * @return array<string, mixed> data returned to the model as JSON
     *
     * @throws ToolError for an expected failure the model should explain (sold out, not found)
     */
    public function run(array $input, ToolContext $context): array;
}
