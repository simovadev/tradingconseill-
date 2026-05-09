<?php

namespace Tests\Unit;

use App\Services\Trading\Agents\BaseAgent;
use PHPUnit\Framework\TestCase;

class BaseAgentJsonExtractionTest extends TestCase
{
    private object $agent;

    protected function setUp(): void
    {
        // Anonymous class qui expose extractJson public pour test
        $this->agent = new class extends BaseAgent
        {
            public function role(): string { return 'test'; }
            public function provider(): string { return 'test'; }
            public function model(): string { return 'test'; }
            public function analyze(\App\Models\Trade $trade): \App\Services\Trading\Agents\AgentResult
            {
                return \App\Services\Trading\Agents\AgentResult::failure('not implemented');
            }
            public function extract(string $s): ?array
            {
                return $this->extractJson($s);
            }
        };
    }

    public function test_pure_json(): void
    {
        $result = $this->agent->extract('{"verdict":"go","score":85}');
        $this->assertSame('go', $result['verdict']);
        $this->assertSame(85, $result['score']);
    }

    public function test_json_in_markdown_code_block(): void
    {
        $input = "```json\n{\"verdict\":\"caution\",\"score\":60}\n```";
        $result = $this->agent->extract($input);
        $this->assertSame('caution', $result['verdict']);
    }

    public function test_json_with_text_before(): void
    {
        $input = "Voici mon analyse :\n{\"verdict\":\"no_go\",\"score\":20}";
        $result = $this->agent->extract($input);
        $this->assertSame('no_go', $result['verdict']);
    }

    public function test_invalid_json_returns_null(): void
    {
        $result = $this->agent->extract('this is not json at all');
        $this->assertNull($result);
    }

    public function test_empty_string_returns_null(): void
    {
        $result = $this->agent->extract('');
        $this->assertNull($result);
    }
}
