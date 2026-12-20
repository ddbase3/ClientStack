<?php declare(strict_types=1);

namespace Base3\ClientStack\Display;

use Base3\CoreFoundation\Api\IMvcView;
use Base3\CoreFoundation\Api\IAssetResolver;
use Base3\CoreFoundation\LinkTarget\Api\ILinkTargetService;
use Base3\UiFoundation\Api\IAudienceEditorView;

final class AudienceEditorView implements IAudienceEditorView {
	public function __construct(private readonly IMvcView $view, private readonly IAssetResolver $assets, private readonly ILinkTargetService $links) {}

	public function render(array $rows, array $groups, array $criteria, array $roles, string $scope, string $csrf, bool $singleUser = false): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->loadBricks('Display');
		foreach (['rows'=>$rows, 'groups'=>$groups, 'criteria'=>$criteria, 'roleOptions'=>$roles, 'userSearchScope'=>$scope, 'csrf'=>$csrf, 'singleUser'=>$singleUser,
			'translations'=>$this->view->getBricks('authorization_audience_editor'),
			'userSearchEndpoint'=>$this->links->getLink(['name'=>AuthorizationAudienceUserSearchDisplay::getName(), 'out'=>'json']),
			'modularSelectModuleUrl'=>$this->assets->resolve('plugin/ClientStack/assets/modularselect/index.js')] as $key=>$value) {
			$this->view->assign($key, $value);
		}
		$this->view->setTemplate('Display/AuthorizationAudienceEditorView.php');
		return $this->view->loadTemplate();
	}

	public function assets(): string {
		$this->view->setPath(dirname(__DIR__, 2));
		$this->view->assign('selectCss', $this->assets->resolve('plugin/ClientStack/assets/modularselect/styles/modularselect.css'));
		$this->view->setTemplate('Display/AuthorizationAudienceEditorAssets.php');
		return $this->view->loadTemplate();
	}
}
