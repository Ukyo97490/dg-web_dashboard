<?php
/**
 * Table des routes. Le troisième argument « false » rend la route accessible sans être connecté.
 *
 * @var \App\Core\Router $router
 */
declare(strict_types=1);

use App\Controllers\AgentController;
use App\Controllers\AlertsController;
use App\Controllers\AuditController;
use App\Controllers\AuthController;
use App\Controllers\BackupsController;
use App\Controllers\DashboardController;
use App\Controllers\SettingsController;
use App\Controllers\SitesController;
use App\Controllers\UpdateController;

// Authentification
$router->get('/login', [AuthController::class, 'showLogin'], false);
$router->post('/login', [AuthController::class, 'login'], false);
$router->get('/login/2fa', [AuthController::class, 'showTwoFactor'], false);
$router->post('/login/2fa', [AuthController::class, 'verifyTwoFactor'], false);
$router->post('/logout', [AuthController::class, 'logout']);

// Vue d'ensemble
$router->get('/', [DashboardController::class, 'index']);
$router->get('/api/overview', [DashboardController::class, 'refresh']);
$router->post('/demo/enable', [DashboardController::class, 'demoEnable']);
$router->post('/demo/disable', [DashboardController::class, 'demoDisable']);

// Sites
$router->get('/sites', [SitesController::class, 'index']);
$router->get('/sites/new', [SitesController::class, 'create']);
$router->post('/sites', [SitesController::class, 'store']);
$router->get('/sites/{id}', [SitesController::class, 'show']);
$router->get('/sites/{id}/edit', [SitesController::class, 'edit']);
$router->post('/sites/{id}', [SitesController::class, 'update']);
$router->post('/sites/{id}/archive', [SitesController::class, 'archive']);
$router->post('/sites/{id}/delete', [SitesController::class, 'destroy']);
$router->post('/sites/{id}/check', [SitesController::class, 'checkNow']);
$router->get('/sites/{id}/thumb', [SitesController::class, 'thumb']);
$router->post('/sites/{id}/thumb', [SitesController::class, 'refreshThumb']);
$router->post('/sites/{id}/thumb/auto', [SitesController::class, 'autoThumb']);

// Agent
$router->post('/sites/agent/pending', [AgentController::class, 'downloadPending']);
$router->get('/sites/{id}/agent/download', [AgentController::class, 'download']);
$router->post('/sites/{id}/agent/test', [AgentController::class, 'test']);
$router->post('/sites/{id}/agent/ping', [AgentController::class, 'testJson']);
$router->post('/sites/{id}/agent/rotate', [AgentController::class, 'rotate']);
$router->get('/sites/{id}/errors', [AgentController::class, 'errors']);
$router->post('/sites/{id}/maintenance/on', [AgentController::class, 'maintenanceOn']);
$router->post('/sites/{id}/maintenance/off', [AgentController::class, 'maintenanceOff']);
$router->post('/sites/{id}/cache', [AgentController::class, 'cacheClear']);
$router->post('/sites/{id}/integrity', [AgentController::class, 'integrityRun']);
$router->post('/sites/{id}/integrity/accept', [AgentController::class, 'integrityAccept']);

// Journal d'audit
$router->get('/audit', [AuditController::class, 'index']);

// Sauvegardes
$router->get('/backups', [BackupsController::class, 'index']);
$router->post('/sites/{id}/backup', [BackupsController::class, 'start']);
$router->post('/backups/start-all', [BackupsController::class, 'startAll']);
$router->post('/backups/{id}/step', [BackupsController::class, 'step']);
$router->get('/backups/{id}/download', [BackupsController::class, 'download']);
$router->post('/backups/{id}/delete', [BackupsController::class, 'delete']);

// Alertes
$router->get('/alerts', [AlertsController::class, 'index']);
$router->post('/alerts/{id}/ack', [AlertsController::class, 'acknowledge']);

// Réglages
$router->get('/settings', [SettingsController::class, 'index']);
$router->post('/settings/mail', [SettingsController::class, 'saveMail']);
$router->post('/settings/mail/test', [SettingsController::class, 'testMail']);
$router->post('/settings/monitoring', [SettingsController::class, 'saveMonitoring']);
$router->post('/settings/security', [SettingsController::class, 'saveSecurity']);
$router->post('/settings/backups', [SettingsController::class, 'saveBackups']);

// Mise à jour de la base après un envoi FTP
$router->post('/update/migrate', [UpdateController::class, 'migrate']);

// Sections à venir (étapes suivantes)
foreach (['/reports'] as $p) {
    $router->get($p, [DashboardController::class, 'soon']);
}
