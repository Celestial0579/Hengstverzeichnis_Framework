<?php
// tests/Unit/Api/ProblemTest.php

namespace Tests\Unit\Api;

use App\Api\Problem;
use PHPUnit\Framework\TestCase;

class ProblemTest extends TestCase {

    public function testGiltNurUnterV1(): void {
        foreach (['/api/v1', '/api/v1/', '/api/v1/horses?a=1', '/api/v1?x'] as $uri) {
            $this->assertTrue(Problem::gilt($uri), $uri);
        }
        foreach (['/', '/api/horses', '/api/v10/x', '/api/openapi', '/katalog?u=/api/v1/x', '/api-keys'] as $uri) {
            $this->assertFalse(Problem::gilt($uri), $uri);
        }
    }

    public function testInhalt(): void {
        $this->assertSame([
            'type' => 'about:blank',
            'title' => 'Not Found',
            'status' => 404,
            'detail' => 'Text',
            'code' => 'not_found',
            'parameter' => 'x',
        ], Problem::inhalt(404, 'not_found', 'Text', ['parameter' => 'x']));
    }
}
