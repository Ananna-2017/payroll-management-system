<?php

declare(strict_types=1);

namespace App\Controllers;

use CodeIgniter\Controller;
use CodeIgniter\HTTP\CLIRequest;
use CodeIgniter\HTTP\IncomingRequest;
use CodeIgniter\HTTP\RequestInterface;
use CodeIgniter\HTTP\ResponseInterface;
use Psr\Log\LoggerInterface;

/**
 * Shared controller helpers and view data.
 */
abstract class BaseController extends Controller
{
    /**
     * Helpers available to every controller and its views.
     *
     * @var list<string>
     */
    protected $helpers = ['auth', 'app', 'form', 'url'];

    /**
     * Common view data.
     *
     * @var array<string, mixed>
     */
    protected array $data = [];

    /**
     * @param CLIRequest|IncomingRequest $request
     */
    public function initController(RequestInterface $request, ResponseInterface $response, LoggerInterface $logger): void
    {
        parent::initController($request, $response, $logger);

        $this->data['authUser'] = auth_user();
    }
}
