<?php

/**
 * Bootstrap for CarelioEMR Clinic Setup Module (Logos, Branding & PDF/Rx Templates).
 */

use OpenEMR\Events\Core\TemplatePageEvent;
use OpenEMR\Menu\MenuEvent;
use Symfony\Component\EventDispatcher\EventDispatcherInterface;

if (isset($classLoader) && is_object($classLoader) && method_exists($classLoader, 'registerNamespaceIfNotExists')) {
    $classLoader->registerNamespaceIfNotExists('OpenEMR\\Modules\\ClinicSetup\\', __DIR__ . DIRECTORY_SEPARATOR . 'src');
} else {
    spl_autoload_register(function ($class) {
        $prefix = 'OpenEMR\\Modules\\ClinicSetup\\';
        $baseDir = __DIR__ . DIRECTORY_SEPARATOR . 'src' . DIRECTORY_SEPARATOR;
        if (strncmp($prefix, $class, strlen($prefix)) !== 0) {
            return;
        }
        $file = $baseDir . str_replace('\\', DIRECTORY_SEPARATOR, substr($class, strlen($prefix))) . '.php';
        if (file_exists($file)) {
            require_once $file;
        }
    });
}

function oe_module_clinic_setup_add_menu(MenuEvent $event): MenuEvent
{
    $menu = $event->getMenu();
    $item = new stdClass();
    $item->requirement = 0;
    $item->target = 'mod_clinic_setup';
    $item->menu_id = 'mod_clinic_setup';
    $item->label = function_exists('xl') ? xl('Clinic Setup (Logos & PDF)') : 'Clinic Setup (Logos & PDF)';
    $item->url = '/interface/modules/custom_modules/oe-module-clinic-setup/index.php';
    $item->children = [];
    $item->acl_req = ['admin', 'practice'];

    foreach ($menu as $top) {
        if (isset($top->menu_id) && in_array($top->menu_id, ['admimg', 'adm'], true)) {
            foreach ($top->children ?? [] as $ch) {
                if (($ch->menu_id ?? '') === 'mod_clinic_setup') {
                    return $event;
                }
                if (isset($ch->label) && strcasecmp(trim((string)$ch->label), 'Clinic') === 0 && isset($ch->children) && is_array($ch->children)) {
                    foreach ($ch->children as $sub) {
                        if (($sub->menu_id ?? '') === 'mod_clinic_setup') {
                            return $event;
                        }
                    }
                    $ch->children[] = $item;
                    $event->setMenu($menu);
                    return $event;
                }
            }
            $top->children[] = $item;
            $event->setMenu($menu);
            return $event;
        }
    }

    $menu[] = $item;
    $event->setMenu($menu);
    return $event;
}

function oe_module_clinic_setup_center_login_logo(TemplatePageEvent $event): void
{
    if ($event->getPageName() === 'login/login.php') {
        $vars = $event->getTwigVariables();
        if (empty($vars['displaySecondaryLogo']) || empty($vars['secondaryLogo'])) {
            $vars['logo_container_class_list'] = ['d-flex', 'justify-content-center', 'align-items-center', 'mb-4', 'w-100'];
            $vars['primary_logo_container_class_list'] = ['text-center', 'mx-auto'];
            $event->setTwigVariables($vars);
        }
    }
}

if (isset($eventDispatcher) && $eventDispatcher instanceof EventDispatcherInterface) {
    $eventDispatcher->addListener(MenuEvent::MENU_UPDATE, 'oe_module_clinic_setup_add_menu');
    $eventDispatcher->addListener(TemplatePageEvent::RENDER_EVENT, 'oe_module_clinic_setup_center_login_logo');
}
