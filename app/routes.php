<?php

declare(strict_types=1);

use App\Controllers\Admin;
use App\Controllers\AuthController;
use App\Controllers\Client;
use App\Controllers\InstallController;
use App\Controllers\PublicController;
use App\Core\Router;

return function (Router $r): void {
    // Installer (only reachable before installation; InstallController enforces the lock).
    $r->get('/install', [InstallController::class, 'show']);
    $r->post('/install', [InstallController::class, 'install']);

    // Public (marketing site + webhooks). Portal hosts rewrite `/` to login.
    $r->get('/', [PublicController::class, 'home']);
    $r->get('/order/{id}', [PublicController::class, 'showOrder'], ['host:site']);
    $r->post('/order/{id}', [PublicController::class, 'order'], ['host:site']);
    $r->post('/contact', [PublicController::class, 'contact'], ['host:site']);
    $r->post('/webhooks/paynow', [PublicController::class, 'paynowWebhook'], ['nocsrf']);
    $r->post('/webhooks/gateway/{gateway}', [PublicController::class, 'gatewayWebhook'], ['nocsrf']);
    $r->get('/webhooks/whatsapp', [\App\Controllers\Webhook\WhatsAppController::class, 'verify'], ['nocsrf']);
    $r->post('/webhooks/whatsapp', [\App\Controllers\Webhook\WhatsAppController::class, 'receive'], ['nocsrf']);
    $r->post('/deploy/hook', [PublicController::class, 'deployHook'], ['nocsrf']);
    $r->get('/cron/run', [PublicController::class, 'webCron']);

    // Authentication
    $r->group(['middleware' => ['guest']], function (Router $r) {
        $r->get('/login', [AuthController::class, 'showLogin']);
        $r->post('/login', [AuthController::class, 'login']);
        $r->get('/register', [AuthController::class, 'showRegister']);
        $r->post('/register', [AuthController::class, 'register']);
        $r->get('/forgot-password', [AuthController::class, 'showForgot']);
        $r->post('/forgot-password', [AuthController::class, 'forgot']);
        $r->get('/reset-password/{token}', [AuthController::class, 'showReset']);
        $r->post('/reset-password/{token}', [AuthController::class, 'reset']);
    });
    $r->post('/logout', [AuthController::class, 'logout']);

    // Staff (Super Admin + Admin) — admin.globalspaceweb.co.zw (unified locally)
    $r->group(['middleware' => ['staff', 'host:admin']], function (Router $r) {
        $r->get('/dashboard', [Admin\DashboardController::class, 'index']);

        $r->get('/customers', [Admin\CustomerController::class, 'index']);
        $r->get('/customers/create', [Admin\CustomerController::class, 'create']);
        $r->post('/customers', [Admin\CustomerController::class, 'store']);
        $r->get('/customers/view/{id}', [Admin\CustomerController::class, 'show']);
        $r->get('/customers/edit/{id}', [Admin\CustomerController::class, 'edit']);
        $r->post('/customers/update/{id}', [Admin\CustomerController::class, 'update']);
        $r->post('/customers/{id}/notes', [Admin\CustomerController::class, 'addNote']);
        $r->post('/customers/{id}/status', [Admin\CustomerController::class, 'toggleStatus']);
        $r->post('/customers/{id}/portal-access', [Admin\CustomerController::class, 'portalAccess']);

        $r->get('/hosting', [Admin\ServiceController::class, 'web']);
        $r->get('/nodejs', [Admin\ServiceController::class, 'nodejs']);
        $r->get('/vps', [Admin\ServiceController::class, 'vps']);
        $r->get('/app-hosting', [Admin\ServiceController::class, 'app']);
        $r->get('/email-hosting', [Admin\ServiceController::class, 'email']);
        $r->get('/hosting/create', [Admin\ServiceController::class, 'create']);
        $r->post('/hosting', [Admin\ServiceController::class, 'store']);
        $r->get('/hosting/view/{id}', [Admin\ServiceController::class, 'show']);
        $r->post('/hosting/update/{id}', [Admin\ServiceController::class, 'update']);
        $r->post('/hosting/{id}/provision', [Admin\ServiceController::class, 'provision']);
        $r->post('/hosting/{id}/vps-provision', [Admin\ServiceController::class, 'vpsProvision']);
        $r->post('/hosting/{id}/vps-details', [Admin\ServiceController::class, 'vpsDetails']);
        $r->post('/hosting/{id}/app-domain', [Admin\ServiceController::class, 'appDomainAdd']);
        $r->post('/hosting/{id}/app-domain/remove', [Admin\ServiceController::class, 'appDomainRemove']);
        $r->post('/hosting/{id}/suspend', [Admin\ServiceController::class, 'suspend']);
        $r->post('/hosting/{id}/unsuspend', [Admin\ServiceController::class, 'unsuspend']);
        $r->post('/hosting/{id}/change-plan', [Admin\ServiceController::class, 'changePlan']);
        $r->post('/hosting/{id}/sync', [Admin\ServiceController::class, 'sync']);
        $r->post('/hosting/{id}/link', [Admin\ServiceController::class, 'link']);
        $r->post('/hosting/{id}/login', [Admin\ServiceController::class, 'login']);
        $r->post('/hosting/{id}/renew', [Admin\ServiceController::class, 'renew']);
        $r->post('/hosting/{id}/cancel', [Admin\ServiceController::class, 'cancel']);
        $r->post('/hosting/{id}/terminate', [Admin\ServiceController::class, 'terminate'], ['super']);

        $r->get('/domains', [Admin\DomainController::class, 'index']);

        $r->get('/accounts', [Admin\ServerAccountController::class, 'index']);
        $r->post('/accounts/{id}/{username}/suspend', [Admin\ServerAccountController::class, 'suspend']);
        $r->post('/accounts/{id}/{username}/unsuspend', [Admin\ServerAccountController::class, 'unsuspend']);
        $r->post('/accounts/{id}/{username}/package', [Admin\ServerAccountController::class, 'changePackage']);
        $r->post('/accounts/{id}/{username}/terminate', [Admin\ServerAccountController::class, 'terminate']);
        $r->post('/accounts/{id}/{username}/login', [Admin\ServerAccountController::class, 'login']);
        $r->post('/accounts/{id}/{username}/reset-password', [Admin\ServerAccountController::class, 'resetPassword']);
        $r->post('/accounts/{id}/{username}/force-password', [Admin\ServerAccountController::class, 'forcePassword']);
        $r->post('/accounts/{id}/{username}/assign', [Admin\ServerAccountController::class, 'assign']);

        $r->get('/external', [Admin\ExternalController::class, 'index']);
        $r->get('/external/create', [Admin\ExternalController::class, 'create']);
        $r->post('/external/create', [Admin\ExternalController::class, 'store']);
        $r->post('/external/{id}/update', [Admin\ExternalController::class, 'update']);
        $r->post('/external/{id}/invoice', [Admin\ExternalController::class, 'invoiceNow']);
        $r->post('/external/{id}/terminate', [Admin\ExternalController::class, 'terminate'], ['super']);
        $r->get('/domains/create', [Admin\DomainController::class, 'create']);
        $r->post('/domains', [Admin\DomainController::class, 'store']);
        $r->get('/domains/view/{id}', [Admin\DomainController::class, 'show']);
        $r->post('/domains/update/{id}', [Admin\DomainController::class, 'update']);
        $r->post('/domains/{id}/register', [Admin\DomainController::class, 'register']);
        $r->post('/domains/{id}/api-register', [Admin\DomainController::class, 'apiRegister']);
        $r->post('/domains/{id}/api-sync', [Admin\DomainController::class, 'apiSync']);
        $r->post('/domains/{id}/renew', [Admin\DomainController::class, 'renew']);
        $r->post('/domains/{id}/status', [Admin\DomainController::class, 'setStatus']);
        $r->get('/domains/pricing', [Admin\DomainController::class, 'pricing']);
        $r->post('/domains/pricing', [Admin\DomainController::class, 'pricingStore'], ['super']);
        $r->post('/domains/pricing/{id}/update', [Admin\DomainController::class, 'pricingUpdate'], ['super']);
        $r->post('/domains/pricing/{id}/delete', [Admin\DomainController::class, 'pricingDelete'], ['super']);

        $r->get('/hosting/plans', [Admin\PlanController::class, 'index']);
        $r->get('/hosting/plans/create', [Admin\PlanController::class, 'create'], ['super']);
        $r->post('/hosting/plans', [Admin\PlanController::class, 'store'], ['super']);
        $r->get('/hosting/plans/edit/{id}', [Admin\PlanController::class, 'edit'], ['super']);
        $r->post('/hosting/plans/update/{id}', [Admin\PlanController::class, 'update'], ['super']);
        $r->get('/hosting/packages', [Admin\PlanController::class, 'packages'], ['super']);
        $r->post('/hosting/packages/save', [Admin\PlanController::class, 'packageSave'], ['super']);
        $r->post('/hosting/packages/delete', [Admin\PlanController::class, 'packageDelete'], ['super']);

        $r->get('/billing/invoices', [Admin\InvoiceController::class, 'index']);
        $r->get('/billing/invoices/create', [Admin\InvoiceController::class, 'create']);
        $r->post('/billing/invoices', [Admin\InvoiceController::class, 'store']);
        $r->get('/billing/invoices/view/{id}', [Admin\InvoiceController::class, 'show']);
        $r->get('/billing/invoices/{id}/pdf', [Admin\InvoiceController::class, 'pdf']);
        $r->post('/billing/invoices/{id}/publish', [Admin\InvoiceController::class, 'publish']);
        $r->post('/billing/invoices/{id}/cancel', [Admin\InvoiceController::class, 'cancel']);
        $r->post('/billing/invoices/{id}/send', [Admin\InvoiceController::class, 'send']);
        $r->post('/billing/invoices/{id}/due-date', [Admin\InvoiceController::class, 'dueDate']);

        $r->get('/payments', [Admin\PaymentController::class, 'index']);
        $r->post('/payments/manual', [Admin\PaymentController::class, 'manual']);
        $r->post('/payments/{id}/verify', [Admin\PaymentController::class, 'verify']);

        $r->get('/automation', [Admin\AutomationController::class, 'index']);
        $r->get('/automation/runs/{id}', [Admin\AutomationController::class, 'run']);
        $r->post('/automation/run', [Admin\AutomationController::class, 'runNow'], ['super']);
        $r->post('/automation/notifications/{id}/retry', [Admin\AutomationController::class, 'retryNotification']);

        $r->get('/backups', [Admin\BackupController::class, 'index'], ['super']);
        $r->post('/backups/create', [Admin\BackupController::class, 'create'], ['super']);
        $r->get('/backups/{id}/download', [Admin\BackupController::class, 'download'], ['super']);
        $r->post('/backups/{id}/delete', [Admin\BackupController::class, 'delete'], ['super']);

        $r->get('/queue', [Admin\QueueController::class, 'index'], ['super']);
        $r->post('/queue/{id}/retry', [Admin\QueueController::class, 'retry'], ['super']);
        $r->post('/queue/run-automation', [Admin\QueueController::class, 'runAutomation'], ['super']);
        $r->get('/ai-usage', [Admin\AiUsageController::class, 'index'], ['super']);

        $r->get('/support', [Admin\SupportController::class, 'index']);
        $r->get('/support/create', [Admin\SupportController::class, 'create']);
        $r->post('/support', [Admin\SupportController::class, 'store']);
        $r->get('/support/tickets/{id}', [Admin\SupportController::class, 'show']);
        $r->post('/support/tickets/{id}/reply', [Admin\SupportController::class, 'reply']);
        $r->post('/support/tickets/{id}/update', [Admin\SupportController::class, 'update']);

        $r->get('/trust-safety', [Admin\AbuseController::class, 'index']);
        $r->post('/trust-safety', [Admin\AbuseController::class, 'store']);
        $r->post('/trust-safety/{id}/status', [Admin\AbuseController::class, 'update']);
        $r->post('/trust-safety/{id}/delete', [Admin\AbuseController::class, 'destroy'], ['super']);

        $r->get('/mail', [Admin\MailController::class, 'index']);
        $r->post('/mail/flags', [Admin\MailController::class, 'flags']);
        $r->get('/mail/message', [Admin\MailController::class, 'show']);
        $r->get('/mail/compose', [Admin\MailController::class, 'compose']);
        $r->post('/mail/send', [Admin\MailController::class, 'send']);
        $r->get('/mail/attachment', [Admin\MailController::class, 'attachment']);

        $r->get('/whatsapp', [Admin\WhatsAppController::class, 'index']);
        $r->get('/whatsapp/bot', [Admin\WhatsAppController::class, 'bot']);
        $r->post('/whatsapp/bot/config', [Admin\WhatsAppController::class, 'saveBotConfig'], ['super']);
        $r->post('/whatsapp/bot/reset-sessions', [Admin\WhatsAppController::class, 'resetSessions'], ['super']);
        $r->get('/whatsapp/{phone}', [Admin\WhatsAppController::class, 'show']);
        $r->post('/whatsapp/{phone}/reply', [Admin\WhatsAppController::class, 'reply']);

        $r->get('/reports', [Admin\ReportController::class, 'index']);

        $r->get('/expenses', [Admin\ExpenseController::class, 'index']);
        $r->post('/expenses', [Admin\ExpenseController::class, 'store']);
        $r->post('/expenses/{id}/delete', [Admin\ExpenseController::class, 'delete'], ['super']);

        $r->get('/website', [Admin\WebsiteController::class, 'index']);
        $r->get('/website/inquiries', [Admin\WebsiteController::class, 'inquiries']);
        $r->post('/website/inquiries/{id}/delete', [Admin\WebsiteController::class, 'deleteInquiry']);
        $r->post('/website/settings', [Admin\WebsiteController::class, 'saveSettings']);
        $r->post('/website/menus', [Admin\WebsiteController::class, 'storeMenu']);
        $r->post('/website/menus/{id}/update', [Admin\WebsiteController::class, 'updateMenu']);
        $r->post('/website/menus/{id}/delete', [Admin\WebsiteController::class, 'deleteMenu']);
        $r->get('/website/pages/create', [Admin\WebsiteController::class, 'create']);
        $r->post('/website/pages', [Admin\WebsiteController::class, 'store']);
        $r->get('/website/pages/edit/{id}', [Admin\WebsiteController::class, 'edit']);
        $r->post('/website/pages/update/{id}', [Admin\WebsiteController::class, 'update']);
        $r->post('/website/pages/{id}/delete', [Admin\WebsiteController::class, 'delete']);
        $r->post('/website/pages/{id}/blocks', [Admin\WebsiteController::class, 'addBlock']);
        $r->post('/website/pages/{id}/blocks/{blockId}/update', [Admin\WebsiteController::class, 'updateBlock']);
        $r->post('/website/pages/{id}/blocks/{blockId}/delete', [Admin\WebsiteController::class, 'deleteBlock']);
        $r->post('/website/pages/{id}/blocks/{blockId}/move', [Admin\WebsiteController::class, 'moveBlock']);
    });

    // Super Admin only
    $r->group(['middleware' => ['super', 'host:admin']], function (Router $r) {
        $r->get('/system-health', [Admin\SystemHealthController::class, 'index']);

        $r->get('/integrations', [Admin\IntegrationController::class, 'index']);
        $r->get('/integrations/providers/create', [Admin\IntegrationController::class, 'create']);
        $r->post('/integrations/providers', [Admin\IntegrationController::class, 'store']);
        $r->get('/integrations/providers/edit/{id}', [Admin\IntegrationController::class, 'edit']);
        $r->post('/integrations/providers/update/{id}', [Admin\IntegrationController::class, 'update']);
        $r->post('/integrations/providers/{id}/test', [Admin\IntegrationController::class, 'test']);
        $r->get('/integrations/providers/{id}/accounts', [Admin\IntegrationController::class, 'accounts']);
        $r->get('/integrations/providers/{id}/capabilities', [Admin\IntegrationController::class, 'capabilities']);
        $r->post('/integrations/providers/{id}/sync', [Admin\IntegrationController::class, 'sync']);
        $r->post('/integrations/providers/{id}/import', [Admin\IntegrationController::class, 'import']);
        $r->post('/integrations/providers/{id}/import-all', [Admin\IntegrationController::class, 'importAll']);
        $r->get('/integrations/licenses', [Admin\Manage2Controller::class, 'index']);
        $r->post('/integrations/licenses/test', [Admin\Manage2Controller::class, 'test']);
        $r->post('/integrations/licenses/lookup', [Admin\Manage2Controller::class, 'lookup']);
        $r->post('/integrations/licenses/reactivate', [Admin\Manage2Controller::class, 'reactivate']);
        $r->post('/integrations/licenses/expire', [Admin\Manage2Controller::class, 'expire']);

        $r->get('/staff', [Admin\StaffController::class, 'index']);
        $r->post('/staff', [Admin\StaffController::class, 'store']);
        $r->post('/staff/{id}/update', [Admin\StaffController::class, 'update']);

        $r->get('/activity-log', [Admin\AuditController::class, 'index']);

        $r->get('/settings', [Admin\SettingsController::class, 'index']);
        $r->get('/settings/system', [Admin\SystemController::class, 'index']);
        $r->post('/settings/system/migrate', [Admin\SystemController::class, 'migrate']);
        $r->post('/settings/system/backup', [Admin\SystemController::class, 'backup']);
        $r->get('/settings/{section}', [Admin\SettingsController::class, 'index']);
        $r->post('/settings/email/test', [Admin\SettingsController::class, 'testEmail']);
        $r->post('/settings/{section}', [Admin\SettingsController::class, 'save']);
    });

    // Client portal — clientzone.globalspaceweb.co.zw (unified locally)
    $r->group(['middleware' => ['client', 'host:client'], 'prefix' => '/client'], function (Router $r) {
        $r->get('/', [Client\DashboardController::class, 'index']);
        $r->get('/services', [Client\ServiceController::class, 'web']);
        $r->get('/nodejs', [Client\ServiceController::class, 'nodejs']);
        $r->get('/vps', [Client\ServiceController::class, 'vps']);
        $r->get('/apps', [Client\ServiceController::class, 'app']);
        $r->get('/email', [Client\ServiceController::class, 'email']);
        $r->get('/services/{id}', [Client\ServiceController::class, 'show']);
        $r->post('/services/{id}/renew', [Client\ServiceController::class, 'renew']);
        $r->post('/services/{id}/change-plan', [Client\ServiceController::class, 'changePlan']);
        $r->post('/services/{id}/login', [Client\ServiceController::class, 'login']);
        $r->post('/services/{id}/domain', [Client\ServiceController::class, 'domainAdd']);
        $r->post('/services/{id}/domain/remove', [Client\ServiceController::class, 'domainRemove']);
        $r->get('/domains', [Client\DomainController::class, 'index']);
        $r->get('/domains/check', [Client\DomainController::class, 'check']);
        $r->get('/domains/order', [Client\DomainController::class, 'order']);
        $r->post('/domains/order', [Client\DomainController::class, 'store']);
        $r->get('/domains/{id}', [Client\DomainController::class, 'show']);
        $r->post('/domains/{id}/renew', [Client\DomainController::class, 'renew']);
        $r->get('/backups', [Client\BackupController::class, 'index']);
        $r->post('/backups', [Client\BackupController::class, 'create']);
        $r->get('/backups/{id}/download', [Client\BackupController::class, 'download']);
        $r->get('/migrate', [Client\BackupController::class, 'guide']);
        $r->get('/ai', [Client\AiController::class, 'index']);
        $r->post('/ai/chat', [Client\AiController::class, 'chat']);
        $r->post('/ai/keys', [Client\AiController::class, 'saveKey']);
        $r->post('/ai/keys/{id}/delete', [Client\AiController::class, 'deleteKey']);
        $r->post('/ai/conversations/{id}/delete', [Client\AiController::class, 'deleteConversation']);
        $r->get('/order', [Client\OrderController::class, 'index']);
        $r->post('/order', [Client\OrderController::class, 'store']);
        $r->get('/invoices', [Client\InvoiceController::class, 'index']);
        $r->get('/invoices/{id}', [Client\InvoiceController::class, 'show']);
        $r->get('/invoices/{id}/pdf', [Client\InvoiceController::class, 'pdf']);
        $r->post('/invoices/{id}/pay', [Client\InvoiceController::class, 'pay']);
        $r->get('/payments', [Client\PaymentController::class, 'index']);
        $r->get('/payments/{reference}/return', [Client\PaymentController::class, 'returned']);
        $r->get('/payments/{reference}/status', [Client\PaymentController::class, 'status']);
        $r->get('/support', [Client\SupportController::class, 'index']);
        $r->get('/support/create', [Client\SupportController::class, 'create']);
        $r->post('/support', [Client\SupportController::class, 'store']);
        $r->get('/support/{id}', [Client\SupportController::class, 'show']);
        $r->post('/support/{id}/reply', [Client\SupportController::class, 'reply']);
        $r->get('/profile', [Client\ProfileController::class, 'index']);
        $r->post('/profile', [Client\ProfileController::class, 'update']);
        $r->post('/profile/password', [Client\ProfileController::class, 'password']);
    });

    // CMS pages last so they cannot steal /dashboard, /client, /login, etc.
    $r->get('/{slug}', [PublicController::class, 'page'], ['host:site']);
};
