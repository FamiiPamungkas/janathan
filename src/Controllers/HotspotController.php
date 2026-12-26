<?php

declare(strict_types=1);

namespace Fame1302\Janathan\Controllers;

use Fame1302\Janathan\Exceptions\RouterosCommandException;
use Fame1302\Janathan\Services\FlashService;
use Fame1302\Janathan\Services\HotspotService;
use Fame1302\Janathan\Services\ProfileService;
use Fame1302\Janathan\Services\RouterRepository;
use Fame1302\Janathan\Services\TranslationService;
use Fame1302\Janathan\Services\VoucherTemplateRenderer;
use Fame1302\Janathan\Services\VoucherTemplateRepository;
use Psr\Http\Message\ResponseInterface as Response;
use Psr\Http\Message\ServerRequestInterface as Request;
use Twig\Environment;

class HotspotController
{
    use RedirectsTrait;

    public function __construct(
        private readonly Environment               $twig,
        private readonly HotspotService            $hotspot,
        private readonly RouterRepository          $routers,
        private readonly FlashService              $flash,
        private readonly VoucherTemplateRepository $templates,
        private readonly VoucherTemplateRenderer   $voucherRenderer,
        private readonly TranslationService        $translator,
        private readonly ProfileService            $profiles
    )
    {
    }

    public function users(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $params = $request->getQueryParams();
        $filters = [
            'q' => isset($params['q']) ? trim((string)$params['q']) : '',
            'profile' => isset($params['profile']) ? trim((string)$params['profile']) : '',
            'comment' => isset($params['comment']) ? trim((string)$params['comment']) : '',
            'status' => isset($params['status']) ? trim((string)$params['status']) : 'all',
            'sort' => isset($params['sort']) ? trim((string)$params['sort']) : 'name',
            'direction' => isset($params['direction']) ? trim((string)$params['direction']) : 'asc',
        ];

        try {
            $data = $this->hotspot->getUsers((int)$_SESSION['router_id'], $filters);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.users');
        }

        $data['voucherTemplates'] = array_merge([$this->templates->default()], $this->templates->all());

        $data['filterQuery'] = $this->buildFilterQuery($data['filters']);
        $data['sortLinks'] = [];
        foreach (['name', 'profile', 'comment', 'uptime', 'bytes_in', 'bytes_out', 'expires', 'status'] as $sort) {
            $sortFilters = $data['filters'];
            $sortFilters['sort'] = $sort;
            $sortFilters['direction'] = $data['filters']['sort'] === $sort
                && $data['filters']['direction'] === 'asc' ? 'desc' : 'asc';
            $data['sortLinks'][$sort] = $this->buildFilterQuery($sortFilters);
        }

        $html = $this->twig->render('pages/hotspot/users.twig', $data);
        $response->getBody()->write($html);

        return $response;
    }

    public function userData(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $user = $this->hotspot->getUserDetail((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            $response->getBody()->write(json_encode(['error' => $e->getMessage()]));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(500);
        }

        if ($user === null) {
            $response->getBody()->write(json_encode(['error' => 'User not found.']));
            return $response->withHeader('Content-Type', 'application/json')->withStatus(404);
        }

        $response->getBody()->write(json_encode($user, JSON_UNESCAPED_UNICODE));
        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    public function activeUsers(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $data = $this->hotspot->getActiveUsers((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.active');
        }

        $html = $this->twig->render('pages/hotspot/active.twig', $data);
        $response->getBody()->write($html);

        return $response;
    }

    public function removeActiveUser(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $this->hotspot->removeActiveUser((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirect($response, $request, 'hotspot.active');
        }

        $this->flash->add('success', $this->translator->trans('hotspot.active.flash.removed'));

        return $this->redirect($response, $request, 'hotspot.active');
    }

    public function activeData(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $data = $this->hotspot->getActiveUsers((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            $payload = [
                'error' => $e->getMessage(),
                'sessions' => [],
                'updatedAt' => date('c'),
            ];
            $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus(200);
        }

        $payload = [
            'error' => null,
            'sessions' => $data['sessions'],
            'updatedAt' => date('c'),
        ];
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    public function hosts(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $data = $this->hotspot->getHosts((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.hosts');
        }

        $html = $this->twig->render('pages/hotspot/hosts.twig', $data);
        $response->getBody()->write($html);

        return $response;
    }

    public function removeHost(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $this->hotspot->removeHost((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirect($response, $request, 'hotspot.hosts');
        }

        $this->flash->add('success', $this->translator->trans('hotspot.hosts.flash.removed'));

        return $this->redirect($response, $request, 'hotspot.hosts');
    }

    public function cookies(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $data = $this->hotspot->getCookies((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.cookies');
        }

        $html = $this->twig->render('pages/hotspot/cookies.twig', $data);
        $response->getBody()->write($html);

        return $response;
    }

    public function cookiesData(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $data = $this->hotspot->getCookies((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            $payload = [
                'error' => $e->getMessage(),
                'cookies' => [],
                'updatedAt' => date('c'),
            ];
            $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus(200);
        }

        $payload = [
            'error' => null,
            'cookies' => $data['cookies'],
            'updatedAt' => date('c'),
        ];
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    public function removeCookie(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $this->hotspot->removeCookie((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirect($response, $request, 'hotspot.cookies');
        }

        $this->flash->add('success', $this->translator->trans('hotspot.cookies.flash.removed'));

        return $this->redirect($response, $request, 'hotspot.cookies');
    }

    public function ipBindings(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $data = $this->hotspot->getIpBindings((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.ip_bindings');
        }

        $html = $this->twig->render('pages/hotspot/ip_bindings.twig', $data);
        $response->getBody()->write($html);

        return $response;
    }

    public function ipBindingsData(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $data = $this->hotspot->getIpBindings((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            $payload = [
                'error' => $e->getMessage(),
                'bindings' => [],
                'updatedAt' => date('c'),
            ];
            $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus(200);
        }

        $payload = [
            'error' => null,
            'bindings' => $data['bindings'],
            'updatedAt' => date('c'),
        ];
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    public function showCreateIpBinding(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        return $this->renderIpBindingForm($request, $response, null, []);
    }

    public function createIpBinding(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $values = $this->extractIpBindingValues($request->getParsedBody());
        $errors = $this->validateIpBinding($values);

        if ($errors !== []) {
            return $this->renderIpBindingForm($request, $response, null, $errors, $values);
        }

        try {
            $this->hotspot->createIpBinding((int)$_SESSION['router_id'], $values);
        } catch (RouterosCommandException $e) {
            [$banner, $fieldErrors] = $this->mapIpBindingRouterError($e->getMessage());

            return $this->renderIpBindingForm($request, $response, null, $fieldErrors + $errors, $values, $banner);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirect($response, $request, 'hotspot.ip_bindings');
        }

        $this->flash->add('success', $this->translator->trans('hotspot.ip_bindings.flash.created'));

        return $this->redirect($response, $request, 'hotspot.ip_bindings');
    }

    public function showEditIpBinding(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $binding = $this->hotspot->getIpBinding((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.ip_bindings');
        }

        if ($binding === null) {
            $this->flash->add('error', $this->translator->trans('hotspot.ip_bindings.flash.not_found'));

            return $this->redirect($response, $request, 'hotspot.ip_bindings');
        }

        return $this->renderIpBindingForm($request, $response, $binding, []);
    }

    public function updateIpBinding(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $values = $this->extractIpBindingValues($request->getParsedBody());
        $errors = $this->validateIpBinding($values, true);

        if ($errors !== []) {
            $values['id'] = $args['id'];

            return $this->renderIpBindingForm($request, $response, $values, $errors, $values);
        }

        try {
            $this->hotspot->updateIpBinding((int)$_SESSION['router_id'], $args['id'], $values);
        } catch (RouterosCommandException $e) {
            [$banner, $fieldErrors] = $this->mapIpBindingRouterError($e->getMessage());
            $values['id'] = $args['id'];

            return $this->renderIpBindingForm($request, $response, $values, $fieldErrors + $errors, $values, $banner);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirect($response, $request, 'hotspot.ip_bindings');
        }

        $this->flash->add('success', $this->translator->trans('hotspot.ip_bindings.flash.updated'));

        return $this->redirect($response, $request, 'hotspot.ip_bindings');
    }

    public function removeIpBinding(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $this->hotspot->removeIpBinding((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirect($response, $request, 'hotspot.ip_bindings');
        }

        $this->flash->add('success', $this->translator->trans('hotspot.ip_bindings.flash.removed'));

        return $this->redirect($response, $request, 'hotspot.ip_bindings');
    }

    /**
     * @return array{address: string, mac: string, type: string, comment: string, disabled: bool}
     */
    private function extractIpBindingValues(mixed $body): array
    {
        $body = is_array($body) ? $body : [];

        return [
            'address' => trim((string)($body['address'] ?? '')),
            'mac' => trim((string)($body['mac'] ?? '')),
            'type' => $this->normalizeBindingType($body['type'] ?? ''),
            'comment' => trim((string)($body['comment'] ?? '')),
            'disabled' => !empty($body['disabled']),
        ];
    }

    private function normalizeBindingType(string $type): string
    {
        return in_array($type, ['regular', 'bypassed', 'blocked'], true) ? $type : 'regular';
    }

    private function validateIpBinding(array $values, bool $isEdit = false): array
    {
        $errors = [];

        if ($values['address'] === '' && $values['mac'] === '') {
            $errors['address'] = $this->translator->trans('hotspot.ip_bindings.address_or_mac_required');
        }

        if (mb_strlen($values['comment']) > 4096) {
            $errors['comment'] = $this->translator->trans('hotspot.ip_bindings.comment_too_long');
        }

        return $errors;
    }

    /**
     * @return array{0: string|null, 1: array<string, string>}
     */
    private function mapIpBindingRouterError(string $message): array
    {
        $messageLower = strtolower($message);

        if (str_contains($messageLower, 'invalid') && str_contains($messageLower, 'mac')) {
            return [
                $message,
                ['mac' => $message],
            ];
        }

        if (str_contains($messageLower, 'invalid') && (str_contains($messageLower, 'ip') || str_contains($messageLower, 'address'))) {
            return [
                $message,
                ['address' => $message],
            ];
        }

        return [$message, []];
    }

    private function renderIpBindingForm(
        Request  $request,
        Response $response,
        ?array   $binding,
        array    $errors,
        array    $values = [],
        ?string  $errorBanner = null
    ): Response
    {
        $isEdit = $binding !== null;

        $html = $this->twig->render('pages/hotspot/ip_binding_form.twig', [
            'binding' => $binding,
            'errors' => $errors,
            'values' => $values,
            'errorBanner' => $errorBanner,
            'formAction' => $isEdit ? 'hotspot.ip_bindings.update' : 'hotspot.ip_bindings.store',
            'formParams' => $isEdit ? ['id' => $binding['id']] : [],
            'isEdit' => $isEdit,
        ]);
        $response->getBody()->write($html);

        return $response->withStatus($errors !== [] ? 422 : 200);
    }

    public function hostsData(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $data = $this->hotspot->getHosts((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            $payload = [
                'error' => $e->getMessage(),
                'hosts' => [],
                'updatedAt' => date('c'),
            ];
            $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE));

            return $response->withHeader('Content-Type', 'application/json; charset=utf-8')->withStatus(200);
        }

        $payload = [
            'error' => null,
            'hosts' => $data['hosts'],
            'updatedAt' => date('c'),
        ];
        $response->getBody()->write(json_encode($payload, JSON_UNESCAPED_UNICODE));

        return $response->withHeader('Content-Type', 'application/json; charset=utf-8');
    }

    public function printUser(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $routerId = (int)$_SESSION['router_id'];
        $id = (string)$args['id'];
        $params = $request->getQueryParams();
        $templateId = (string)($params['template'] ?? '0');

        try {
            $user = $this->hotspot->getUserForPrint($routerId, $id);
        } catch (\Throwable $e) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.print_reach_error'));
            return $this->redirect($response, $request, 'hotspot.users');
        }

        if ($user === null) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.not_found'));
            return $this->redirect($response, $request, 'hotspot.users');
        }

        try {
            $profile = $this->profiles->getProfileByName($routerId, $user['profile']) ??
                [
                    'name' => $user['profile'],
                    'color' => '',
                    'price' => '',
                ];
        } catch (\Throwable $e) {
            $profile = [
                'name' => $user['profile'],
                'color' => '',
                'price' => '',
            ];
        }

        $useDefault = $templateId === '0' || $templateId === 'default';
        $template = $useDefault ? null : $this->templates->find((int)$templateId);

        if ($template === null) {
            $html = $this->voucherRenderer->renderDefaultUser($user, $profile);
        } else {
            $html = $this->voucherRenderer->renderCustomUser($template, $user, $profile);
        }

        $html = preg_replace('#</body>#i', '<script>window.print();</script></body>', $html, 1) ?? $html;

        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function printUsers(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $routerId = (int)$_SESSION['router_id'];
        $params = $request->getQueryParams();
        $ids = isset($params['ids']) && is_array($params['ids'])
            ? array_values(array_filter(array_map('strval', $params['ids'])))
            : [];
        $templateId = (string)($params['template'] ?? '0');

        if ($ids === []) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.print_no_users_selected'));

            return $this->redirect($response, $request, 'hotspot.users');
        }

        try {
            $result = $this->hotspot->getUsersForPrintByIds($routerId, $ids);
        } catch (\Throwable $e) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.print_reach_error_many'));

            return $this->redirect($response, $request, 'hotspot.users');
        }

        if ($result['users'] === []) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.print_no_users'));

            return $this->redirect($response, $request, 'hotspot.users');
        }

        $useDefault = $templateId === '0' || $templateId === 'default';
        $template = $useDefault ? null : $this->templates->find((int)$templateId);

        if ($template === null) {
            $html = $this->voucherRenderer->renderUsersDefault($result['users'], $result['profiles']);
        } else {
            $html = $this->voucherRenderer->renderUsersCustom($template, $result['users'], $result['profiles']);
        }

        $html = preg_replace('#</body>#i', '<script>window.print();</script></body>', $html, 1) ?? $html;

        $response->getBody()->write($html);

        return $response->withHeader('Content-Type', 'text/html; charset=utf-8');
    }

    public function exportUsers(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $routerId = (int)$_SESSION['router_id'];
        $params = $request->getQueryParams();
        $filters = [
            'q' => isset($params['q']) ? trim((string)$params['q']) : '',
            'profile' => isset($params['profile']) ? trim((string)$params['profile']) : '',
            'comment' => isset($params['comment']) ? trim((string)$params['comment']) : '',
            'status' => isset($params['status']) ? trim((string)$params['status']) : 'all',
        ];
        $format = strtolower(trim((string)($params['format'] ?? 'csv')));
        if (!in_array($format, ['csv', 'rsc'], true)) {
            $format = 'csv';
        }
        $preview = isset($params['preview']) && $params['preview'] !== '' && $params['preview'] !== '0';

        try {
            $result = $this->hotspot->getUsersForExport($routerId, $filters);
        } catch (\Throwable $e) {
            return $this->renderExportError($response, $request, 'Cannot reach the router to export users.');
        }

        $users = $result['users'];
        if ($users === []) {
            return $this->renderExportError($response, $request, 'No users to export for the selected filters.');
        }

        if ($format === 'rsc') {
            $downloadContent = $this->buildRscScript($users);
            $downloadMime = 'text/plain';
            $downloadFilename = 'hotspot-users-' . date('Ymd-His') . '.rsc';
        } else {
            $downloadContent = $this->buildCsv($users);
            $downloadMime = 'text/csv';
            $downloadFilename = 'hotspot-users-' . date('Ymd-His') . '.csv';
        }

        if ($preview) {
            $html = $this->twig->render('pages/hotspot/export_preview.twig', [
                'format' => $format,
                'formatLabel' => $format === 'rsc' ? 'Script' : 'CSV',
                'users' => $users,
                'scriptText' => $format === 'rsc' ? $downloadContent : '',
                'downloadContent' => $downloadContent,
                'downloadFilename' => $downloadFilename,
                'downloadMime' => $downloadMime,
                'backUrl' => $this->urlFor($request, 'hotspot.users'),
            ]);
            $response->getBody()->write($html);

            return $response;
        }

        $response->getBody()->write($downloadContent);

        return $response
            ->withHeader('Content-Type', $downloadMime . '; charset=utf-8')
            ->withHeader('Content-Disposition', 'attachment; filename="' . $downloadFilename . '"')
            ->withHeader('Cache-Control', 'no-store, no-cache, must-revalidate, max-age=0');
    }

    private function renderExportError(Response $response, Request $request, string $message): Response
    {
        $html = $this->twig->render('pages/hotspot/export_preview.twig', [
            'format' => '',
            'formatLabel' => '',
            'users' => [],
            'scriptText' => '',
            'downloadContent' => '',
            'downloadFilename' => '',
            'downloadMime' => '',
            'error' => $message,
            'backUrl' => $this->urlFor($request, 'hotspot.users'),
        ]);
        $response->getBody()->write($html);

        return $response;
    }

    /**
     * @param list<array<string, mixed>> $users
     */
    private function buildCsv(array $users): string
    {
        $stream = fopen('php://temp', 'r+');
        fputcsv($stream, [
            'name', 'password', 'profile', 'comment', 'disabled', 'server', 'mac_address',
        ]);
        foreach ($users as $u) {
            fputcsv($stream, [
                $u['name'], $u['password'], $u['profile'], $u['comment'],
                $u['disabled'] ? 'yes' : 'no', $u['server'], $u['mac_address'],
            ]);
        }
        rewind($stream);
        $csv = (string)stream_get_contents($stream);
        fclose($stream);

        return $csv;
    }

    /**
     * @param list<array<string, mixed>> $users
     */
    private function buildRscScript(array $users): string
    {
        $lines = ['# Hotspot users export - ' . date('Y-m-d H:i:s')];
        foreach ($users as $u) {
            $parts = [
                '/ip hotspot user add',
                'name=' . $this->rscValue((string)$u['name']),
                'profile=' . $this->rscValue((string)$u['profile']),
                'comment=' . $this->rscValue((string)$u['comment']),
                'disabled=' . ($u['disabled'] ? 'yes' : 'no'),
            ];

            $server = (string)$u['server'];
            if ($server !== '' && $server !== 'all' && $server !== '*0') {
                $parts[] = 'server=' . $this->rscValue($server);
            }
            if ((string)$u['mac_address'] !== '') {
                $parts[] = 'mac-address=' . (string)$u['mac_address'];
            }
            if ((string)$u['password'] !== '' && (string)$u['password'] !== '**') {
                $parts[] = 'password=' . $this->rscValue((string)$u['password']);
            }

            $line = implode(' ', $parts);
            if ((string)$u['password'] === '**') {
                $line = '# Password obscured by RouterOS - user not re-importable as-is:' . "\n" . '# ' . $line;
            }
            $lines[] = $line;
        }

        return implode("\n", $lines) . "\n";
    }

    private function rscValue(string $value): string
    {
        $escaped = str_replace(['\\', '"'], ['\\\\', '\\"'], $value);

        return '"' . $escaped . '"';
    }

    public function showGenerate(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $routerId = (int)$_SESSION['router_id'];
        $profiles = [];
        $profilesWithPrefix = [];
        $servers = [];

        try {
            $profiles = $this->profiles->getProfileNames($routerId);
            $profilesWithPrefix = $this->profiles->getProfiles($routerId)['profiles'];
            $servers = $this->hotspot->getServerNames($routerId);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.users');
        }

        $prefixMap = [];
        foreach ($profilesWithPrefix as $p) {
            $prefixMap[$p['name']] = $p['prefix'] ?? '';
        }

        $html = $this->twig->render('pages/hotspot/generate.twig', [
            'profiles' => $profiles,
            'servers' => $servers,
            'prefixMap' => $prefixMap,
            'errors' => [],
            'values' => [],
            'errorBanner' => null,
            'formAction' => 'hotspot.users.generate.store',
        ]);
        $response->getBody()->write($html);

        return $response;
    }

    public function generateUsers(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $values = $this->extractGenerateValues($request->getParsedBody());
        $errors = $this->validateGenerate($values);

        if ($errors !== []) {
            return $this->renderGenerateForm($request, $response, $errors, $values);
        }

        try {
            $result = $this->hotspot->generateUsers((int)$_SESSION['router_id'], $values);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirect($response, $request, 'hotspot.users.generate');
        }

        if ($result['created'] > 0) {
            $this->flash->add('success', $this->translator->trans('hotspot.users.flash.generated', ['count' => $result['created']]));
        }
        if ($result['failed'] > 0) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.generated_failed', [
                'count' => $result['failed'],
                'errors' => implode('; ', array_slice($result['errors'], 0, 5)),
            ]));
        }

        return $this->redirectUsers($response, $request, [
            'profile' => $values['profile'],
            'comment' => $result['comment'] ?? null,
        ]);
    }

    public function showCreateUser(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $params = $request->getQueryParams();
        $defaults = [];
        if (isset($params['profile']) && trim((string)$params['profile']) !== '') {
            $defaults['profile'] = trim((string)$params['profile']);
        }

        return $this->renderUserForm($request, $response, null, [], $defaults, null, $this->listFiltersFromQuery($request));
    }

    public function createUser(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $body = $request->getParsedBody();
        $isDuplicate = is_array($body) && !empty($body['is_duplicate']);
        $values = $this->extractUserValues($body);
        $errors = $this->validateUser($values, false);

        if ($errors !== []) {
            return $this->renderUserForm($request, $response, null, $errors, $values, null, $this->listFiltersFromRequest($request), $isDuplicate);
        }

        try {
            $this->hotspot->createUser((int)$_SESSION['router_id'], $values);
        } catch (RouterosCommandException $e) {
            [$banner, $fieldErrors] = $this->mapUserRouterError($e->getMessage());

            return $this->renderUserForm($request, $response, null, $fieldErrors + $errors, $values, $banner, $this->listFiltersFromRequest($request), $isDuplicate);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        $this->flash->add('success', $this->translator->trans('hotspot.users.flash.created', ['name' => $values['name']]));

        return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
    }

    public function showEditUser(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $user = $this->hotspot->getUser((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.users');
        }

        if ($user === null) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.not_found'));

            return $this->redirect($response, $request, 'hotspot.users');
        }

        return $this->renderUserForm($request, $response, $user, [], [], null, $this->listFiltersFromQuery($request));
    }

    public function showDuplicateUser(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        try {
            $values = $this->hotspot->getUserForDuplicate((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.users');
        }

        if ($values === null) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.not_found'));

            return $this->redirect($response, $request, 'hotspot.users');
        }

        return $this->renderUserForm($request, $response, null, [], $values, null, $this->listFiltersFromQuery($request), true);
    }

    public function updateUser(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $values = $this->extractUserValues($request->getParsedBody());
        $errors = $this->validateUser($values, true);

        if ($errors !== []) {
            $values['id'] = $args['id'];

            return $this->renderUserForm($request, $response, $values, $errors, $values, null, $this->listFiltersFromRequest($request));
        }

        try {
            $this->hotspot->updateUser((int)$_SESSION['router_id'], $args['id'], $values);
        } catch (RouterosCommandException $e) {
            [$banner, $fieldErrors] = $this->mapUserRouterError($e->getMessage());
            $values['id'] = $args['id'];

            return $this->renderUserForm($request, $response, $values, $fieldErrors + $errors, $values, $banner, $this->listFiltersFromRequest($request));
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirect($response, $request, 'hotspot.users');
        }

        $this->flash->add('success', $this->translator->trans('hotspot.users.flash.updated', ['name' => $values['name']]));

        return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
    }

    public function deleteUser(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $filters = $this->listFiltersFromRequest($request);

        try {
            $this->hotspot->removeUser((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirectUsers($response, $request, $filters);
        }

        $this->flash->add('success', $this->translator->trans('hotspot.users.flash.removed'));

        return $this->redirectUsers($response, $request, $filters);
    }

    public function deleteUsers(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $body = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];
        $ids = isset($body['user_ids']) && is_array($body['user_ids'])
            ? array_values(array_filter(array_map('strval', $body['user_ids'])))
            : [];
        $includeActive = !empty($body['include_active']);

        if ($ids === []) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.delete_users_required'));

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        try {
            $result = $this->hotspot->deleteUsersByIds((int)$_SESSION['router_id'], $ids, $includeActive);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        if ($result['deleted'] > 0) {
            $message = $this->translator->trans('hotspot.users.flash.deleted_selected', ['count' => $result['deleted']]);
            if (!$includeActive && $result['skipped'] > 0) {
                $message .= ' ' . $this->translator->trans('hotspot.users.flash.deleted_skipped', ['count' => $result['skipped']]);
            }
            $this->flash->add('success', $message);
        } else {
            $this->flash->add('info', $this->translator->trans('hotspot.users.flash.deleted_none_selected'));
        }

        return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
    }

    public function resetCounters(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $body = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];
        $ids = isset($body['user_ids']) && is_array($body['user_ids'])
            ? array_values(array_filter(array_map('strval', $body['user_ids'])))
            : [];

        if ($ids === []) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.reset_users_required'));

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        try {
            $reset = $this->hotspot->resetCounters((int)$_SESSION['router_id'], $ids);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        if ($reset > 0) {
            $this->flash->add('success', $this->translator->trans('hotspot.users.flash.counters_reset', ['count' => $reset]));
        } else {
            $this->flash->add('info', $this->translator->trans('hotspot.users.flash.reset_none'));
        }

        return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
    }

    public function changeExpiry(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $body = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];
        $ids = isset($body['user_ids']) && is_array($body['user_ids'])
            ? array_values(array_filter(array_map('strval', $body['user_ids'])))
            : [];
        $newExpiry = isset($body['new_expiry']) ? trim((string) $body['new_expiry']) : '';

        if ($ids === []) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.change_expiry_required'));

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        if ($newExpiry === '' || preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $newExpiry) !== 1) {
            $this->flash->add('error', $this->translator->trans('hotspot.users.flash.change_expiry_invalid'));

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        $formatted = str_replace('T', ' ', $newExpiry) . ':00';

        try {
            $result = $this->hotspot->changeExpiryByIds((int) $_SESSION['router_id'], $ids, $formatted);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        if ($result['updated'] > 0) {
            $message = $this->translator->trans('hotspot.users.flash.expiry_changed', ['count' => $result['updated']]);
            if ($result['failed'] > 0) {
                $message .= ' ' . $this->translator->trans('hotspot.users.flash.expiry_failed', ['count' => $result['failed']]);
            }
            $this->flash->add('success', $message);
        } else {
            $this->flash->add('info', $this->translator->trans('hotspot.users.flash.expiry_none'));
        }

        return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
    }

    public function changeLimits(Request $request, Response $response): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $body = is_array($request->getParsedBody()) ? $request->getParsedBody() : [];
        $ids = isset($body['user_ids']) && is_array($body['user_ids'])
            ? array_values(array_filter(array_map('strval', $body['user_ids'])))
            : [];
        $uptimeMode = $body['uptime_mode'] ?? 'keep';
        $dataMode = $body['data_mode'] ?? 'keep';
        $values = $this->extractUserSettings($body);
        $values['server'] = 'all';

        if ($ids === []) {
            $this->flash->add('error', $this->translator->trans('hotspot.bulk_change_limits.required'));

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        if (!in_array($uptimeMode, ['keep', 'set', 'unlimited'], true)
            || !in_array($dataMode, ['keep', 'set', 'unlimited'], true)
            || ($uptimeMode === 'keep' && $dataMode === 'keep')
            || ($uptimeMode === 'set' && $values['limit_uptime'] === '')
            || ($dataMode === 'set' && $values['data_limit'] === '')
        ) {
            $this->flash->add('error', $this->translator->trans('hotspot.bulk_change_limits.invalid'));

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        if ($uptimeMode !== 'set') {
            $values['limit_uptime'] = '';
        }
        if ($dataMode !== 'set') {
            $values['data_limit'] = '';
            $values['data_limit_unit'] = 'MB';
        }
        $errors = $this->validateUserSettings($values);
        if ($errors !== []) {
            $this->flash->add('error', implode(' ', $errors));
            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }
        if ($uptimeMode === 'keep') {
            unset($values['limit_uptime']);
        }
        if ($dataMode === 'keep') {
            unset($values['data_limit']);
        }

        try {
            $result = $this->hotspot->changeUsersLimitsByIds((int) $_SESSION['router_id'], $ids, $values);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
        }

        if ($result['updated'] > 0) {
            $message = $this->translator->trans('hotspot.bulk_change_limits.success', ['count' => $result['updated']]);
            $this->flash->add('success', $message);
        }
        if ($result['failed'] > 0) {
            $this->flash->add('error', $this->translator->trans('hotspot.bulk_change_limits.failed', ['count' => $result['failed']]));
        }

        return $this->redirectUsers($response, $request, $this->listFiltersFromRequest($request));
    }

    public function resetUserCounters(Request $request, Response $response, array $args): Response
    {
        if (($redirect = $this->withoutRouter($request, $response)) !== null) {
            return $redirect;
        }

        $filters = $this->listFiltersFromRequest($request);

        try {
            $this->hotspot->resetUserCounter((int)$_SESSION['router_id'], $args['id']);
        } catch (\Throwable $e) {
            $this->flash->add('error', $e->getMessage());

            return $this->redirectUsers($response, $request, $filters);
        }

        $this->flash->add('success', $this->translator->trans('hotspot.users.flash.counter_reset'));

        return $this->redirectUsers($response, $request, $filters);
    }

    private function renderUserForm(
        Request  $request,
        Response $response,
        ?array   $user,
        array    $errors,
        array    $values = [],
        ?string  $errorBanner = null,
        array    $listFilters = [],
        bool     $isDuplicate = false
    ): Response
    {
        $profiles = [];
        $servers = [];

        try {
            $profiles = $this->profiles->getProfileNames((int)$_SESSION['router_id']);
            $servers = $this->hotspot->getServerNames((int)$_SESSION['router_id']);
        } catch (\Throwable $e) {
            if ($errorBanner === null) {
                $errorBanner = $e->getMessage();
            }
        }

        $listBackUrl = \Slim\Routing\RouteContext::fromRequest($request)->getRouteParser()->urlFor('hotspot.users');
        $listQuery = $this->buildFilterQuery($listFilters);
        if ($listQuery !== '') {
            $listBackUrl .= '?' . $listQuery;
        }

        $html = $this->twig->render('pages/hotspot/user_form.twig', [
            'user' => $user,
            'errors' => $errors,
            'values' => $values,
            'profiles' => $profiles,
            'servers' => $servers,
            'errorBanner' => $errorBanner,
            'formAction' => $user === null ? 'hotspot.users.store' : 'hotspot.users.update',
            'formParams' => $user === null ? [] : ['id' => $user['id']],
            'isEdit' => $user !== null,
            'isDuplicate' => $isDuplicate,
            'listBackUrl' => $listBackUrl,
            'listFilters' => $listFilters,
        ]);
        $response->getBody()->write($html);

        return $response->withStatus($errors !== [] ? 422 : 200);
    }

    private function renderGenerateForm(
        Request  $request,
        Response $response,
        array    $errors,
        array    $values = []
    ): Response
    {
        $routerId = (int)$_SESSION['router_id'];
        $profiles = [];
        $prefixMap = [];
        $servers = [];

        try {
            $profiles = $this->profiles->getProfileNames($routerId);
            foreach ($this->profiles->getProfiles($routerId)['profiles'] as $p) {
                $prefixMap[$p['name']] = $p['prefix'] ?? '';
            }
            $servers = $this->hotspot->getServerNames($routerId);
        } catch (\Throwable $e) {
            return $this->renderUnreachable($request, $response, $e, 'hotspot.users');
        }

        $html = $this->twig->render('pages/hotspot/generate.twig', [
            'profiles' => $profiles,
            'servers' => $servers,
            'prefixMap' => $prefixMap,
            'errors' => $errors,
            'values' => $values,
            'errorBanner' => null,
            'formAction' => 'hotspot.users.generate.store',
        ]);
        $response->getBody()->write($html);

        return $response->withStatus($errors !== [] ? 422 : 200);
    }

    /**
     * @param array{q?: string, profile?: string, comment?: string, status?: string, sort?: string, direction?: string} $filters
     */
    private function redirectUsers(Response $response, Request $request, array $filters = []): Response
    {
        $url = \Slim\Routing\RouteContext::fromRequest($request)->getRouteParser()->urlFor('hotspot.users');
        $query = $this->buildFilterQuery($filters);

        if ($query !== '') {
            $url .= '?' . $query;
        }

        return $response->withHeader('Location', $url)->withStatus(302);
    }

    /**
     * Build the user-list filter query string (without the leading "?") from a filter array.
     *
     * @param array{q?: string, profile?: string, comment?: string, status?: string, sort?: string, direction?: string} $filters
     */
    private function buildFilterQuery(array $filters): string
    {
        $query = [];

        $q = trim((string)($filters['q'] ?? ''));
        $profile = trim((string)($filters['profile'] ?? ''));
        $comment = trim((string)($filters['comment'] ?? ''));
        $status = trim((string)($filters['status'] ?? ''));
        $sort = strtolower(trim((string)($filters['sort'] ?? 'name')));
        $direction = strtolower(trim((string)($filters['direction'] ?? 'asc')));

        if ($q !== '') {
            $query['q'] = $q;
        }
        if ($profile !== '') {
            $query['profile'] = $profile;
        }
        if ($comment !== '') {
            $query['comment'] = $comment;
        }
        if ($status !== '' && $status !== 'all') {
            $query['status'] = $status;
        }
        if ($sort !== '' && $sort !== 'name') {
            $query['sort'] = $sort;
        }
        if ($direction !== '' && $direction !== 'asc') {
            $query['direction'] = $direction;
        }

        return $query !== [] ? http_build_query($query) : '';
    }

    /**
     * Read user-list filter values from a POST request body (transported via
     * hidden "list_filter_*" fields so they cannot collide with form controls).
     *
     * @return array{q: string, profile: string, comment: string, status: string, sort: string, direction: string}
     */
    private function listFiltersFromRequest(Request $request): array
    {
        $body = $request->getParsedBody();

        return $this->normalizeListFilters(is_array($body) ? $body : [], 'list_filter_');
    }

    /**
     * Read user-list filter values from GET query parameters.
     *
     * @return array{q: string, profile: string, comment: string, status: string, sort: string, direction: string}
     */
    private function listFiltersFromQuery(Request $request): array
    {
        return $this->normalizeListFilters($request->getQueryParams());
    }

    /**
     * @param array<string, mixed> $filters
     * @return array{q: string, profile: string, comment: string, status: string, sort: string, direction: string}
     */
    private function normalizeListFilters(array $filters, string $prefix = ''): array
    {
        $sort = strtolower(trim((string)($filters[$prefix . 'sort'] ?? 'name')));
        $direction = strtolower(trim((string)($filters[$prefix . 'direction'] ?? 'asc')));

        if (!in_array($sort, ['name', 'profile', 'comment', 'uptime', 'bytes_in', 'bytes_out', 'expires', 'status'], true)) {
            $sort = 'name';
        }
        if (!in_array($direction, ['asc', 'desc'], true)) {
            $direction = 'asc';
        }

        return [
            'q' => trim((string)($filters[$prefix . 'q'] ?? '')),
            'profile' => trim((string)($filters[$prefix . 'profile'] ?? '')),
            'comment' => trim((string)($filters[$prefix . 'comment'] ?? '')),
            'status' => trim((string)($filters[$prefix . 'status'] ?? 'all')),
            'sort' => $sort,
            'direction' => $direction,
        ];
    }

    /**
     * @return array{server: string, name: string, password: string, profile: string, limit_uptime: string, data_limit: string, data_limit_unit: string, comment: string, disabled: bool}
     */
    private function extractUserValues(mixed $body): array
    {
        $body = is_array($body) ? $body : [];

        return array_merge($this->extractUserSettings($body), [
            'name' => trim((string)($body['name'] ?? '')),
            'password' => (string)($body['password'] ?? ''),
            'profile' => trim((string)($body['profile'] ?? '')),
            'comment' => trim((string)($body['comment'] ?? '')),
            'disabled' => !empty($body['disabled']),
        ]);
    }

    private function validateUser(array $values, bool $isEdit): array
    {
        $errors = $this->validateUserSettings($values);

        if ($values['name'] === '') {
            $errors['name'] = 'Name is required.';
        } elseif (mb_strlen($values['name']) > 247) {
            $errors['name'] = 'Name must be 247 characters or fewer.';
        }

        if (!$isEdit && $values['password'] === '') {
            $errors['password'] = 'Password is required.';
        } elseif ($values['password'] !== '' && mb_strlen($values['password']) > 247) {
            $errors['password'] = 'Password must be 247 characters or fewer.';
        }

        if ($values['profile'] === '') {
            $errors['profile'] = 'Profile is required.';
        }

        if (mb_strlen($values['comment']) > 4096) {
            $errors['comment'] = 'Comment must be 4096 characters or fewer.';
        }

        return $errors;
    }

    /**
     * @return array{server: string, limit_uptime: string, data_limit: string, data_limit_unit: string}
     */
    private function extractUserSettings(array $body): array
    {
        return [
            'server' => trim((string)($body['server'] ?? 'all')),
            'limit_uptime' => trim((string)($body['limit_uptime'] ?? '')),
            'data_limit' => trim((string)($body['data_limit'] ?? '')),
            'data_limit_unit' => trim((string)($body['data_limit_unit'] ?? 'MB')),
        ];
    }

    private function validateUserSettings(array $values): array
    {
        $errors = [];

        if ($values['server'] === '') {
            $errors['server'] = $this->translator->trans('hotspot.user_form.server_required');
        }

        if ($values['limit_uptime'] !== ''
            && $values['limit_uptime'] !== '0'
            && preg_match('/^(?=.+)(?:\d+w)?(?:\d+d)?(?:\d+h)?(?:\d+m)?(?:\d+s)?$/i', $values['limit_uptime']) !== 1
            && preg_match('/^(?:\d+w)?(?:\d+d)? ?\d{1,2}:[0-5]\d:[0-5]\d$/i', $values['limit_uptime']) !== 1
        ) {
            $errors['limit_uptime'] = $this->translator->trans('hotspot.user_form.limit_uptime_invalid');
        }

        $dataLimitUnit = $values['data_limit_unit'];
        $dataLimit = $values['data_limit'];
        if (!in_array($dataLimitUnit, ['B', 'MB', 'GB'], true)
            || ($dataLimit !== '' && (
                $dataLimitUnit === 'B'
                    ? (preg_match('/^\d+$/', $dataLimit) !== 1
                        || filter_var($dataLimit, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false)
                    : (preg_match('/^\d+(?:\.(?:0+|5(?:0+)?))?$/', $dataLimit) !== 1 || (float)$dataLimit > 1000000)
            ))
        ) {
            $errors['data_limit'] = $this->translator->trans('hotspot.user_form.data_limit_invalid');
        }

        return $errors;
    }

    /**
     * @return array{server: string, limit_uptime: string, data_limit: string, data_limit_unit: string, qty: int, profile: string, prefix: string, comment: string, char_lowercase: bool, char_uppercase: bool, char_numbers: bool, name_length: int, password_length: int, password_same_as_username: bool}
     */
    private function extractGenerateValues(mixed $body): array
    {
        $body = is_array($body) ? $body : [];

        $nameLength = (int)($body['name_length'] ?? 6);
        $passwordLength = (int)($body['password_length'] ?? 4);

        return array_merge($this->extractUserSettings($body), [
            'qty' => (int)($body['qty'] ?? 0),
            'profile' => trim((string)($body['profile'] ?? '')),
            'prefix' => trim((string)($body['prefix'] ?? '')),
            'comment' => trim((string)($body['comment'] ?? '')),
            'char_lowercase' => !empty($body['char_lowercase']),
            'char_uppercase' => !empty($body['char_uppercase']),
            'char_numbers' => !empty($body['char_numbers']),
            'name_length' => $nameLength < 1 ? 1 : $nameLength,
            'password_length' => $passwordLength < 1 ? 1 : $passwordLength,
            'password_same_as_username' => !empty($body['password_same_as_username']),
        ]);
    }

    private function validateGenerate(array $values): array
    {
        $errors = [];

        if ($values['qty'] < 1) {
            $errors['qty'] = 'Quantity must be at least 1.';
        } elseif ($values['qty'] > 1000) {
            $errors['qty'] = 'Quantity cannot exceed 1000.';
        }

        if ($values['profile'] === '') {
            $errors['profile'] = 'Profile is required.';
        }

        $errors = array_merge($errors, $this->validateUserSettings($values));

        if (!$values['char_lowercase'] && !$values['char_uppercase'] && !$values['char_numbers']) {
            $errors['character'] = $this->translator->trans('hotspot.generate.char_set_required');
        }

        $lengths = [4, 6, 8, 10, 12, 16, 20, 24];
        if (!in_array($values['name_length'], $lengths, true)) {
            $errors['name_length'] = 'Select a name length.';
        }
        if (!$values['password_same_as_username'] && !in_array($values['password_length'], $lengths, true)) {
            $errors['password_length'] = 'Select a password length.';
        }

        if (mb_strlen($values['comment']) > 4096) {
            $errors['comment'] = 'Comment must be 4096 characters or fewer.';
        }

        return $errors;
    }

    /**
     * @return array{0: string, 1: array<string, string>}
     */
    private function mapUserRouterError(string $message): array
    {
        $map = [
            'name' => 'name',
            'password' => 'password',
            'profile' => 'profile',
            'comment' => 'comment',
            'disabled' => 'disabled',
        ];

        if (preg_match("/unknown parameter ['\"]?([a-z0-9-]+)['\"]?/i", $message, $m) === 1) {
            $attr = strtolower($m[1]);
            if (isset($map[$attr])) {
                return [
                    $message,
                    [$map[$attr] => 'Router rejected this field (' . $attr . '). ' . $message],
                ];
            }
        }

        return [$message, []];
    }
}
