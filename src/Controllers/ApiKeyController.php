<?php

declare(strict_types=1);

namespace Clicktrack\Controllers;

use Clicktrack\Http\Flash;
use Clicktrack\Http\Request;
use Clicktrack\Http\Response;
use Clicktrack\Repositories\ApiKeyRepository;
use Clicktrack\Security\Token;

final class ApiKeyController extends Controller
{
    public function index(Request $request): Response
    {
        $this->requireUser();
        return $this->view('api-keys.index', [
            'title' => 'API keys',
            'keys' => (new ApiKeyRepository())->list(),
            'newKey' => Flash::take('new_api_key'),
        ]);
    }

    public function store(Request $request): Response
    {
        $this->requireUser();
        $this->verifyCsrf($request);
        $name = substr($request->string('name'), 0, 120);
        if ($name === '') {
            $this->flash('error', 'Give the key a name so you know where it is used.');
            return $this->redirect('/api-keys');
        }
        $key = Token::apiKey();
        $id = (new ApiKeyRepository())->create($name, $key['prefix'], $key['hash']);
        Flash::put('new_api_key', $key['plain']);
        $this->audit($request, 'api_key.created', 'api_key', $id, ['name' => $name]);
        $this->flash('success', 'API key created. Copy it now — it will not be shown again.');
        return $this->redirect('/api-keys');
    }

    public function revoke(Request $request, string $id): Response
    {
        $this->requireUser();
        $this->verifyCsrf($request);
        if (ctype_digit($id)) {
            (new ApiKeyRepository())->revoke((int) $id);
            $this->audit($request, 'api_key.revoked', 'api_key', (int) $id);
        }
        $this->flash('success', 'API key revoked.');
        return $this->redirect('/api-keys');
    }
}
