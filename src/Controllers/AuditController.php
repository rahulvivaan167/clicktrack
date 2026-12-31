<?php

declare(strict_types=1);

namespace Clicktrack\Controllers;

use Clicktrack\Http\Request;
use Clicktrack\Http\Response;
use Clicktrack\Repositories\AuditRepository;

final class AuditController extends Controller
{
    public function index(Request $request): Response
    {
        $this->requireUser();
        return $this->view('audit.index', [
            'title' => 'Audit log',
            'entries' => (new AuditRepository())->recent(200),
        ]);
    }
}
