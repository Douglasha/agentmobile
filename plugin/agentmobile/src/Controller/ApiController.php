<?php

namespace GlpiPlugin\Agentmobile\Controller;

use Glpi\Controller\AbstractController;
use Glpi\Http\Firewall;
use Glpi\Security\Attribute\SecurityStrategy;
use GlpiPlugin\Agentmobile\ApiService;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;

/**
 * Rotas Symfony (GLPI 11+) consumidas pelo Agent Mobile APK.
 * Prefixo automático: /plugins/agentmobile
 */
final class ApiController extends AbstractController
{
    #[Route('/api/enroll', name: 'agentmobile_api_enroll', methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function enroll(Request $request): Response
    {
        $res = ApiService::handleEnroll($this->decodeJson($request));
        return new JsonResponse($res['body'], $res['status_code']);
    }

    #[Route('/api/inventory', name: 'agentmobile_api_inventory', methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function inventory(Request $request): Response
    {
        $auth = $this->extractToken($request);
        $res  = ApiService::handleInventory($auth, $this->decodeJson($request));
        return new JsonResponse($res['body'], $res['status_code']);
    }

    #[Route('/api/heartbeat', name: 'agentmobile_api_heartbeat', methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function heartbeat(Request $request): Response
    {
        $auth = $this->extractToken($request);
        $res  = ApiService::handleHeartbeat($auth, $this->decodeJson($request));
        return new JsonResponse($res['body'], $res['status_code']);
    }

    #[Route('/api/admin-auth', name: 'agentmobile_api_admin_auth', methods: ['POST'])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function adminAuth(Request $request): Response
    {
        $auth = $this->extractToken($request);
        $res  = ApiService::handleAdminAuth($auth, $this->decodeJson($request));
        return new JsonResponse($res['body'], $res['status_code']);
    }

    #[Route('/api/version', name: 'agentmobile_api_version', methods: ['GET'])]
    #[SecurityStrategy(Firewall::STRATEGY_NO_CHECK)]
    public function version(): Response
    {
        $res = ApiService::handleVersion();
        return new JsonResponse($res['body'], $res['status_code']);
    }

    /**
     * Extrai o token de X-Agent-Token, Authorization ou variáveis Apache/PHP-FPM.
     */
    private function extractToken(Request $request): string
    {
        $candidates = [
            $request->headers->get('X-Agent-Token', ''),
            $request->headers->get('Authorization', ''),
            $_SERVER['HTTP_X_AGENT_TOKEN'] ?? '',
            $_SERVER['HTTP_AUTHORIZATION'] ?? '',
            $_SERVER['REDIRECT_HTTP_AUTHORIZATION'] ?? '',
        ];

        foreach ($candidates as $value) {
            $trimmed = trim((string) $value);
            if ($trimmed !== '') {
                return $trimmed;
            }
        }

        if (function_exists('getallheaders')) {
            foreach (getallheaders() as $key => $value) {
                $lower = strtolower((string) $key);
                if (($lower === 'x-agent-token' || $lower === 'authorization') && trim((string) $value) !== '') {
                    return trim((string) $value);
                }
            }
        }

        return '';
    }

    /**
     * @return array<string, mixed>|null
     */
    private function decodeJson(Request $request): ?array
    {
        $content = trim($request->getContent());
        if ($content === '') {
            return null;
        }
        $decoded = json_decode($content, true);
        return is_array($decoded) ? $decoded : null;
    }
}
