<?php
declare(strict_types=1);
namespace Multiempresa\Http;
use Multiempresa\Domain\Failure;

/** Public company screens receive plain guidance; diagnostics stay in administrative logs. */
final class TenantError
{
    public static function message(int $status): string
    {
        return match($status){
            401=>'Sua sessão expirou. Entre novamente para continuar.',
            403=>'Você não tem permissão para realizar esta ação. Se precisar de ajuda, entre em contato com o suporte.',
            404=>'A página solicitada não foi encontrada.',
            405=>'Esta ação não está disponível.',
            421=>'Este endereço não está disponível. Entre em contato com o suporte.',
            429=>'Aguarde um momento e tente novamente.',
            default=>'Não foi possível concluir a solicitação. Tente novamente. Se o problema persistir, entre em contato com o suporte.',
        };
    }
    public static function render(\Throwable $e): void
    {
        $status=$e instanceof Failure?$e->status:503;
        $reason=$e instanceof Failure?$e->reason:'module_unavailable';
        $journal = dirname(__DIR__, 4).'/application/services/MonitorJournal.php';
        if (is_file($journal)) {
            require_once $journal;
            \app\services\MonitorJournal::record('multiempresa','falha',$reason,\app\services\MonitorJournal::databaseCode($e) ?: $status);
        }
        $stage = $status === 503 ? match ($reason) {
            'module_updating' => 'Os módulos desta empresa estão sendo atualizados.',
            'core_changed' => 'A sincronização da nova versão do sistema está pendente.',
            'core_update_pending' => 'A empresa aguarda a atualização do seu banco de dados.',
            'core_updating' => 'A atualização do banco de dados está em andamento.',
            default => null,
        } : null;
        $message=$stage ?? match ($reason) {
            'maintenance' => 'A empresa está em manutenção. Consulte o andamento na instalação principal.',
            default => self::message($status),
        };
        $html=str_contains(strtolower($_SERVER['HTTP_ACCEPT']??''),'text/html')
            &&strtolower($_SERVER['HTTP_X_REQUESTED_WITH']??'')!=='xmlhttprequest';
        $route=$GLOBALS['pme_context']->route??($_GET['__pme_route']??($_SERVER['REQUEST_URI']??''));
        if(is_string($route)&&preg_match('~(?:^|/)api/v1(?:/|$)~',$route)){$html=false;}
        $path = is_string($route) ? parse_url($route, PHP_URL_PATH) : null;
        $refresh = $stage !== null && $html && ($_SERVER['REQUEST_METHOD'] ?? '') === 'GET'
            && empty($_GET) && is_string($path) && preg_match('~(?:^|/)admin/?$~D', $path);
        if(!headers_sent()){
            if ($stage !== null) { header('Retry-After: 8'); }
            http_response_code($status);header('Cache-Control: no-store');
            header('Content-Type: '.($html?'text/html':'application/json').'; charset=utf-8');
        }
        if ($html && $stage !== null) {
            require dirname(__DIR__,2).'/views/tenant_update.php';
            return;
        }
        if($html){require dirname(__DIR__,2).'/views/tenant_error.php';return;}
        // Preserve API error codes while using the same safe, user-facing message.
        echo json_encode(['error'=>$reason,'message'=>$message],JSON_UNESCAPED_UNICODE|JSON_INVALID_UTF8_SUBSTITUTE);
    }
}
