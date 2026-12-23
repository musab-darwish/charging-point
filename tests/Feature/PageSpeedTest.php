<?php

use App\Models\Customer;
use App\Models\User;
use Illuminate\Support\Facades\Process;

test('a page is sent compressed to a browser that asks for it', function () {
    $this->actingAs(User::factory()->create());

    $plain = $this->get('/')->assertOk()->assertHeaderMissing('Content-Encoding')->getContent();
    $response = $this->get('/', ['Accept-Encoding' => 'gzip, deflate, br'])->assertOk()->assertHeader('Content-Encoding', 'gzip');

    expect($response->headers->get('Vary'))->toContain('Accept-Encoding')
        ->and(strlen($response->getContent()))->toBeLessThan(strlen($plain) / 3)
        ->and(gzdecode($response->getContent()))->toContain('شغل اليوم');
});

test('short answers and downloads are sent as they are', function () {
    $this->actingAs(User::factory()->owner()->create());
    Customer::factory()->create();

    $this->get('/customers/search?q=لا أحد', ['Accept-Encoding' => 'gzip'])->assertOk()->assertHeaderMissing('Content-Encoding');
    $this->get(route('debtors.export'), ['Accept-Encoding' => 'gzip'])->assertHeaderMissing('Content-Encoding');
});

test('the browser keeps the CSS, JavaScript and fonts', function () {
    // The real server (server.php), over a throwaway public folder.
    $public = sys_get_temp_dir().DIRECTORY_SEPARATOR.'page-speed-'.uniqid();
    mkdir($public.'/build/assets', recursive: true);
    $script = str_repeat("console.log('charging');\n", 200);
    file_put_contents($public.'/build/assets/app-Ab_1-2.js', $script);
    file_put_contents($public.'/build/assets/font-1.woff2', 'font');
    file_put_contents($public.'/build/assets/font-1.woff', 'older font');
    file_put_contents($public.'/build/manifest.json', '{}');
    file_put_contents($public.'/index.php', '<?php echo "the app";');

    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $address = stream_socket_get_name($socket, false);
    fclose($socket);

    $server = Process::path($public)->start([PHP_BINARY, '-S', $address, base_path('server.php')]);

    $get = function (string $path, array $headers = []) use ($address) {
        $context = stream_context_create(['http' => ['header' => $headers, 'ignore_errors' => true, 'timeout' => 5]]);
        $body = @file_get_contents("http://{$address}{$path}", false, $context);

        return [$body, implode("\n", http_get_last_response_headers() ?? [])];
    };

    try {
        for ($try = 0; $try < 50 && $get('/')[0] === false; $try++) {
            usleep(100_000);
        }

        [$body, $headers] = $get('/build/assets/app-Ab_1-2.js', ['Accept-Encoding: gzip']);
        expect($headers)->toContain('200 OK')
            ->toContain('Cache-Control: public, max-age=31536000, immutable')
            ->toContain('Content-Type: text/javascript')
            ->toContain('Content-Encoding: gzip')
            ->and(gzdecode($body))->toBe($script);

        // Asked again on a reload: nothing to send.
        [$body, $headers] = $get('/build/assets/app-Ab_1-2.js', ['If-None-Match: W/"app-Ab_1-2.js"']);
        expect($headers)->toContain('304')->and($body)->toBe('');

        [$body, $headers] = $get('/build/assets/font-1.woff2', ['Accept-Encoding: gzip']);
        expect($body)->toBe('font')->and($headers)->toContain('font/woff2')->not->toContain('Content-Encoding');

        // Browsers pick this one of the two (its @font-face comes last).
        expect($get('/build/assets/font-1.woff')[1])->toContain('immutable')->toContain('Content-Type: font/woff');

        // Files whose names don't change aren't kept, and nothing outside the folder is reached.
        expect($get('/build/manifest.json')[1])->not->toContain('immutable')
            ->and($get('/build/assets/..%2Fmanifest.json')[1])->not->toContain('immutable')
            ->and($get('/build/assets/gone.js')[0])->toBe('the app')
            ->and($get('/')[0])->toBe('the app');
    } finally {
        $server->stop();
        foreach (['/build/assets/app-Ab_1-2.js', '/build/assets/font-1.woff2', '/build/assets/font-1.woff', '/build/manifest.json', '/index.php'] as $file) {
            unlink($public.$file);
        }
        rmdir($public.'/build/assets');
        rmdir($public.'/build');
        @rmdir($public);
    }
});

test('only menu links and day arrows load ahead, never a customer from a list', function () {
    // A row is touched to scroll too: its page would wait ready with a balance that may get old.
    $this->actingAs(User::factory()->owner()->create());
    $customer = Customer::factory()->create();

    preg_match('#<script type="speculationrules">(.*?)</script>#s', $this->get('/')->getContent(), $match);
    $rule = json_decode($match[1], true, flags: JSON_THROW_ON_ERROR)['prefetch'][0];

    expect($rule['where']['selector_matches'])->toBe('nav a, a[data-ahead]')
        ->and($rule['eagerness'])->toBe('conservative');

    $page = new DOMDocument;
    @$page->loadHTML($this->get('/customers')->getContent());
    $list = new DOMXPath($page);
    $row = $list->query('//a[@href="'.route('customers.show', $customer).'"]')->item(0);

    expect($row)->not->toBeNull()
        ->and($row->hasAttribute('data-ahead'))->toBeFalse()
        ->and($list->query('ancestor::nav', $row)->length)->toBe(0);
});
