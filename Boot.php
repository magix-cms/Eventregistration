<?php
declare(strict_types=1);

namespace Plugins\Eventregistration;

use App\Component\Hook\HookManager;
use Magepattern\Component\Tool\SmartyTool;
use Plugins\Eventregistration\db\EventAdminDb;
use Plugins\Eventregistration\db\EventFrontDb;

class Boot
{
    public function register(): void
    {
        $module = 'news';
        $idKey = 'id_news';

        // --- BACKEND : Chargé uniquement côté Administration ---
        if (class_exists(\App\Backend\Controller\BaseController::class)) {
            HookManager::register("{$module}_edit_tab", 'Eventregistration', function (array $params): string {
                $smarty = SmartyTool::getInstance('admin');
                $file = ROOT_DIR . 'plugins' . DS . 'Eventregistration' . DS . 'views' . DS . 'admin' . DS . 'hooks' . DS . 'tab_button.tpl';
                return $smarty->templateExists($file) ? $smarty->fetch($file) : '';
            });

            HookManager::register("{$module}_edit_content", 'Eventregistration', function (array $params) use ($idKey): string {
                $smarty = SmartyTool::getInstance('admin');
                $idNews = (int)($params[$idKey] ?? 0);

                if ($idNews <= 0) {
                    return '';
                }

                $db = new EventAdminDb();
                $smarty->assign([
                    'id_news'      => $idNews,
                    'event_config' => $db->getEventConfig($idNews),
                    'hashtoken'    => $smarty->getTemplateVars('hashtoken')
                ]);

                $file = ROOT_DIR . 'plugins' . DS . 'Eventregistration' . DS . 'views' . DS . 'admin' . DS . 'hooks' . DS . 'tab_content.tpl';
                return $smarty->templateExists($file) ? $smarty->fetch($file) : '';
            });
        }

        // --- FRONTEND : Chargé uniquement côté Site Public ---
        if (class_exists(\App\Frontend\Controller\BaseController::class)) {
            HookManager::register('displayNewsBottom', 'Eventregistration', function (array $params): string {
                return \Plugins\Eventregistration\src\FrontendController::renderForm($params);
            });

            if (class_exists('\Plugins\GoogleRecaptcha\src\FrontendController')) {
                \Plugins\GoogleRecaptcha\src\FrontendController::addInjectCondition(function (string $currentModule) use ($module): bool {
                    if ($currentModule !== $module) {
                        return true;
                    }

                    $idItem = (int)($_GET['id'] ?? 0);
                    if ($idItem <= 0) {
                        return false;
                    }

                    $db = new EventFrontDb();
                    $config = $db->getEventConfig($idItem);

                    if (empty($config) || (int)$config['registration_enabled'] !== 1) {
                        return false;
                    }

                    return true;
                });
            }
        }
    }
}