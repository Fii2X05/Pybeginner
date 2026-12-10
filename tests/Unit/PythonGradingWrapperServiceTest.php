<?php

namespace Tests\Unit;

use App\Models\TestCase as ExerciseTestCase;
use App\Services\PythonGradingWrapperService;
use Tests\TestCase;

class PythonGradingWrapperServiceTest extends TestCase
{
    /**
     * Memastikan generateToken menghasilkan token unik dengan awalan PYB_RESULT_.
     */
    public function test_generate_token_returns_unique_prefixed_hex_string(): void
    {
        $service = new PythonGradingWrapperService;

        $firstToken = $service->generateToken();
        $secondToken = $service->generateToken();

        $this->assertStringStartsWith('PYB_RESULT_', $firstToken);
        $this->assertSame(43, strlen($firstToken));
        $this->assertMatchesRegularExpression('/^PYB_RESULT_[0-9a-f]{32}$/', $firstToken);
        $this->assertNotSame($firstToken, $secondToken);
    }

    /**
     * Memastikan wrap menyusun kode Python beserta test case stdin dan assertion serta token.
     */
    public function test_wrap_embeds_user_code_serialized_test_cases_and_token(): void
    {
        $service = new PythonGradingWrapperService;
        $token = 'PYB_RESULT_testtoken123';

        $stdinCase = new ExerciseTestCase([
            'input_data' => ['stdin' => '5'],
            'expected_output' => '10',
            'assertion_code' => null,
            'is_hidden' => false,
            'weight' => -5,
        ]);
        $stdinCase->id = 101;

        $assertionCase = new ExerciseTestCase([
            'input_data' => null,
            'expected_output' => null,
            'assertion_code' => '  assert double(3) == 6  ',
            'is_hidden' => true,
            'weight' => 50,
        ]);
        $assertionCase->id = 102;

        $wrapped = $service->wrap("def double(x):\n    return x * 2", collect([$stdinCase, $assertionCase]), $token);

        $this->assertStringContainsString('_USER_CODE = "def double(x):\n    return x * 2"', $wrapped);
        $this->assertStringContainsString('_RESULT_TOKEN = "PYB_RESULT_testtoken123"', $wrapped);
        $this->assertStringContainsString('"id":101', $wrapped);
        $this->assertStringContainsString('"mode":"stdin"', $wrapped);
        $this->assertStringContainsString('"input":"5"', $wrapped);
        $this->assertStringContainsString('"weight":0', $wrapped);
        $this->assertStringContainsString('"id":102', $wrapped);
        $this->assertStringContainsString('"mode":"assertion"', $wrapped);
        $this->assertStringContainsString('"assertion_code":"assert double(3) == 6"', $wrapped);
        $this->assertStringContainsString('"is_hidden":true', $wrapped);
    }

    /**
     * Memastikan parseOutput mengekstrak payload JSON valid sesuai token pada stdout.
     */
    public function test_parse_output_extracts_valid_json_payload_matching_token(): void
    {
        $service = new PythonGradingWrapperService;
        $token = 'PYB_RESULT_abc123';
        $payload = [
            'compile_error' => null,
            'runtime_error' => null,
            'user_stdout' => "halo\n",
            'results' => [
                ['test_case_id' => 1, 'passed' => true],
            ],
        ];

        $stdout = "Output debug biasa\n{$token}:".json_encode($payload, JSON_THROW_ON_ERROR)."\n";
        $parsed = $service->parseOutput($stdout, $token);

        $this->assertSame($payload, $parsed);
    }

    /**
     * Memastikan parseOutput mengembalikan null jika stdout kosong, token tidak cocok, atau JSON rusak.
     */
    public function test_parse_output_returns_null_for_empty_missing_or_invalid_payload(): void
    {
        $service = new PythonGradingWrapperService;
        $token = 'PYB_RESULT_abc123';

        $this->assertNull($service->parseOutput(null, $token));
        $this->assertNull($service->parseOutput('', $token));
        $this->assertNull($service->parseOutput('PYB_RESULT_lain:{"ok":true}', $token));
        $this->assertNull($service->parseOutput("{$token}:{json_tidak_valid", $token));
    }
}
