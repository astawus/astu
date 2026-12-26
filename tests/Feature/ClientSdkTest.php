<?php

namespace Tests\Feature;

use App\Services\OpenApiSpecification;
use Illuminate\Support\Facades\File;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class ClientSdkTest extends TestCase
{
    private function requireNode(): void
    {
        static $available = null;

        if ($available === null) {
            $process = new Process(['node', '--version']);
            $process->run();
            $available = $process->isSuccessful();
        }

        if (! $available) {
            $this->markTestSkipped('Node.js is required to exercise the browser SDK runtime.');
        }
    }

    private function runNode(string $script): string
    {
        $this->requireNode();

        $process = new Process(['node', '-e', $script]);
        $process->setTimeout(30);
        $process->run();

        $this->assertTrue(
            $process->isSuccessful(),
            'Node SDK test failed: '.trim($process->getErrorOutput()."\n".$process->getOutput())
        );

        return trim($process->getOutput());
    }

    private function loaderScript(): string
    {
        $script = <<<'JS'
const fs = require('node:fs');
const vm = require('node:vm');
const assert = require('node:assert/strict');

function loadSdk(fetchImpl) {
    const context = {
        URL,
        URLSearchParams,
        AbortController,
        setTimeout,
        clearTimeout,
        Promise,
        console,
        fetch: fetchImpl,
    };
    vm.createContext(context);
    vm.runInContext(
        fs.readFileSync(__SDK_PATH__, 'utf8'),
        context,
        { filename: 'iems-api-client.js' }
    );

    return context.IemsApi;
}

function jsonResponse(status, body) {
    const text = JSON.stringify(body);

    return {
        ok: status >= 200 && status < 300,
        status,
        headers: {
            get: (name) => name.toLowerCase() === 'content-type' ? 'application/json' : null,
        },
        text: async () => text,
    };
}
JS;

        return str_replace('__SDK_PATH__', json_encode(public_path('assets/iems-api-client.js')), $script);
    }

    public function test_sdk_operation_table_matches_every_openapi_operation(): void
    {
        $script = $this->loaderScript().<<<'JS'

const Sdk = loadSdk();

console.log(JSON.stringify({
    version: Sdk.version,
    operations: Sdk.operations,
    prototype: Object.getOwnPropertyNames(Sdk.prototype),
}));
JS;

        $result = json_decode($this->runNode($script), true, 512, JSON_THROW_ON_ERROR);
        $spec = app(OpenApiSpecification::class)->build();

        $expected = [];

        foreach ($spec['paths'] as $path => $item) {
            foreach ($item as $method => $operation) {
                if (! in_array($method, ['get', 'post', 'put', 'patch', 'delete'], true)) {
                    continue;
                }

                $expected[$operation['operationId']] = [
                    'method' => strtoupper($method),
                    'path' => $path,
                ];
            }
        }

        ksort($expected);
        ksort($result['operations']);

        $this->assertSame('1.0.0', $result['version']);
        $this->assertCount(55, $expected);
        $this->assertSame($expected, $result['operations']);

        foreach (array_keys($expected) as $operationId) {
            $this->assertContains($operationId, $result['prototype'], 'SDK is missing method '.$operationId.'.');
        }

        $source = File::get(public_path('assets/iems-api-client.js'));
        $this->assertStringNotContainsString('eval(', $source);
        $this->assertStringNotContainsString('innerHTML', $source);
        $this->assertStringNotContainsString('document.write', $source);
    }

    public function test_sdk_sends_auth_tenant_query_path_and_body_values(): void
    {
        $script = $this->loaderScript().<<<'JS'

(async () => {
    const calls = [];
    const Sdk = loadSdk(async (url, init) => {
        calls.push({ url: String(url), init });

        if (String(url).endsWith('/auth/login')) {
            return jsonResponse(201, { token: 'new-token', token_type: 'Bearer' });
        }

        if (String(url).endsWith('/auth/logout')) {
            return jsonResponse(200, { message: 'Logged out.' });
        }

        return jsonResponse(200, { data: ['ok'] });
    });

    const api = new Sdk({
        baseUrl: 'https://school.example/api/v1/',
        token: 'tok-123',
        schoolId: 42,
    });

    const list = await api.studentsIndex({
        query: { q: 'Jane Doe', status: 'active', page: 2 },
    });

    assert.equal(JSON.stringify(list), JSON.stringify({ data: ['ok'] }));
    assert.equal(calls[0].url, 'https://school.example/api/v1/students?page=2&q=Jane+Doe&status=active');
    assert.equal(calls[0].init.method, 'GET');
    assert.equal(calls[0].init.headers.Accept, 'application/json');
    assert.equal(calls[0].init.headers.Authorization, 'Bearer tok-123');
    assert.equal(calls[0].init.headers['X-School-Id'], '42');
    assert.equal(calls[0].init.headers['Content-Type'], undefined);
    assert.equal(calls[0].init.body, undefined);

    await api.studentsShow({ params: { student: 'S/ 1' } });

    assert.equal(calls[1].url, 'https://school.example/api/v1/students/S%2F%201');

    const loginApi = new Sdk({ baseUrl: 'https://school.example/api/v1' });
    await loginApi.authLogin({
        body: { login: 'admin@example.com', password: 'secret' },
    });

    assert.equal(calls[2].url, 'https://school.example/api/v1/auth/login');
    assert.equal(calls[2].init.method, 'POST');
    assert.equal(calls[2].init.headers['Content-Type'], 'application/json');
    assert.deepEqual(JSON.parse(calls[2].init.body), {
        login: 'admin@example.com',
        password: 'secret',
    });
    assert.equal(loginApi.getToken(), 'new-token');

    await loginApi.authLogout();

    assert.equal(calls[3].url, 'https://school.example/api/v1/auth/logout');
    assert.equal(calls[3].init.headers.Authorization, 'Bearer new-token');
    assert.equal(loginApi.getToken(), null);
    assert.equal(api.getToken(), 'tok-123');

    console.log('ok');
})().catch((error) => {
    console.error(error);
    process.exit(1);
});
JS;

        $this->assertSame('ok', $this->runNode($script));
    }

    public function test_sdk_surfaces_errors_timeouts_and_invalid_operations(): void
    {
        $script = $this->loaderScript().<<<'JS'

(async () => {
    const Sdk = loadSdk(async (url, init) => {
        const target = String(url);

        if (target.includes('/students')) {
            return jsonResponse(422, {
                message: 'The given data was invalid.',
                errors: { q: ['Bad query'] },
            });
        }

        if (target.includes('/health')) {
            return jsonResponse(503, { message: 'Service unavailable.' });
        }

        if (target.includes('/slow')) {
            return new Promise((resolve, reject) => {
                if (init && init.signal) {
                    init.signal.addEventListener('abort', () => {
                        const error = new Error('Aborted');
                        error.name = 'AbortError';
                        reject(error);
                    });
                }
            });
        }

        return jsonResponse(200, { ok: true });
    });

    const api = new Sdk({ baseUrl: 'https://school.example/api/v1' });

    await assert.rejects(api.studentsIndex({ query: { q: 'x' } }), (error) => {
        assert.equal(error instanceof Sdk.IemsApiError, true);
        assert.equal(error.status, 422);
        assert.equal(error.message, 'The given data was invalid.');
        assert.equal(error.body.errors.q[0], 'Bad query');

        return true;
    });

    await assert.rejects(api.health(), (error) => {
        assert.equal(error instanceof Sdk.IemsApiError, true);
        assert.equal(error.status, 503);
        assert.equal(error.message, 'Service unavailable.');

        return true;
    });

    await assert.rejects(api.operation('notAnOperation'), (error) => {
        assert.equal(error instanceof Sdk.IemsApiError, true);
        assert.equal(error.status, 0);
        assert.match(error.message, /Unknown API operation/);

        return true;
    });

    await assert.rejects(api.studentsShow(), (error) => {
        assert.equal(error instanceof Sdk.IemsApiError, true);
        assert.equal(error.status, 0);
        assert.match(error.message, /Missing required path parameter: student/);

        return true;
    });

    const timeoutApi = new Sdk({
        baseUrl: 'https://school.example/api/v1',
        timeout: 20,
    });

    await assert.rejects(timeoutApi.request('GET', '/slow'), (error) => {
        assert.equal(error instanceof Sdk.IemsApiError, true);
        assert.equal(error.status, 0);
        assert.match(error.message, /timed out/);

        return true;
    });

    console.log('ok');
})().catch((error) => {
    console.error(error);
    process.exit(1);
});
JS;

        $this->assertSame('ok', $this->runNode($script));
    }
}
