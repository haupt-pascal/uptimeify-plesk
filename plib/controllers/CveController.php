<?php

/**
 * CVE tab: shows what this server runs (OS, Plesk, components), how it maps to the uptimeify
 * CVE catalog and what the server monitor costs in quota slots. Nothing is created until the
 * admin clicks the button; afterwards the scheduled sync keeps the products up to date.
 */

declare(strict_types=1);

class CveController extends pm_Controller_Action
{
    public function init(): void
    {
        parent::init();

        $this->view->pageTitle = $this->lmsg('pageTitle', ['brand' => Modules_Uptimeify_Settings::getBrandName()]);

        $this->view->tabs = [
            ['title' => $this->lmsg('tabs.dashboard'), 'action' => 'index', 'controller' => 'index'],
            ['title' => $this->lmsg('tabs.filter'), 'action' => 'index', 'controller' => 'filter'],
            ['title' => $this->lmsg('tabs.cve'), 'action' => 'index', 'controller' => 'cve'],
            ['title' => $this->lmsg('tabs.settings'), 'action' => 'index', 'controller' => 'settings'],
        ];
    }

    public function indexAction(): void
    {
        if (!Modules_Uptimeify_Settings::hasApiToken() || !Modules_Uptimeify_Settings::isValidated()) {
            $this->_status->addMessage('info', $this->lmsg('dashboard.notConnected'));
            $this->_forward('index', 'settings');
            return;
        }

        $service = Modules_Uptimeify_Sync_CveSyncService::create();
        $form    = new pm_Form_Simple();

        if ($this->getRequest()->isPost() && $form->isValid($this->getRequest()->getPost())) {
            $this->confirm($service);
            $this->_helper->json(['redirect' => pm_Context::getActionUrl('cve', 'index')]);
            return;
        }

        $this->view->customerSet = Modules_Uptimeify_Settings::getCveServerCustomerPublicId() !== '';
        $this->view->monitorName = Modules_Uptimeify_Sync_CveSyncService::monitorName();
        $this->view->suggestion  = null;
        $this->view->quota       = null;
        $this->view->loadError   = null;

        try {
            $suggestion = $service->suggestion();
            $this->view->suggestion = $suggestion;
            if ($suggestion['next'] !== [] && $suggestion['changed']) {
                $this->view->quota = $service->quotaPreview(count($suggestion['next']), $suggestion['monitorPublicId']);
            }
        } catch (Modules_Uptimeify_Api_Exception_ApiException $e) {
            $this->view->loadError = $e->getMessage();
        }

        $suggestion = $this->view->suggestion;
        $canSubmit  = is_array($suggestion) && $suggestion['products'] !== [] && $suggestion['changed']
            && ($suggestion['monitorPublicId'] !== '' || $this->view->customerSet);
        if ($canSubmit) {
            $form->addControlButtons([
                'cancelHidden' => true,
                'sendTitle'    => $this->lmsg($suggestion['monitorPublicId'] === '' ? 'cve.create' : 'cve.applyNow'),
            ]);
        }
        $this->view->form = $canSubmit ? $form : null;
    }

    private function confirm(Modules_Uptimeify_Sync_CveSyncService $service): void
    {
        try {
            if (Modules_Uptimeify_Settings::getCveServerMonitorPublicId() === '') {
                $service->createServerMonitor();
                $this->_status->addMessage('info', $this->lmsg('cve.created'));
                return;
            }
            $this->_status->addMessage('info', $this->lmsg('cve.result.' . $service->maintain()));
        } catch (Modules_Uptimeify_Api_Exception_ApiException $e) {
            $this->_status->addMessage('error', $e->getMessage());
        }
    }
}
