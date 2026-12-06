<?php declare(strict_types=1);

namespace Base3\ClientStack\Test\GlobalChatbotLauncher;

use Base3\CoreFoundation\Authorization\Api\IAuthorizationService;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationDecision;
use Base3\CoreFoundation\Authorization\Dto\AuthorizationRequest;

/** Explicit decision fixture for the standalone bootstrap regression. */
final class GlobalChatbotLauncherTestAuthorization implements IAuthorizationService {

	public function __construct(private readonly AuthorizationDecision $decision) {}

	public function getDefaultAuthority(): string {
		return 'test';
	}

	public function decide(AuthorizationRequest $request): AuthorizationDecision {
		if ($request->authority !== 'test' || $request->permission->scope !== 'feature' || $request->permission->permission !== 'globalchatbotlauncherfeature') {
			throw new \LogicException('Unexpected authorization request.');
		}
		return $this->decision;
	}

	public function decideMany(array $requests): array {
		return array_map(fn(AuthorizationRequest $request): AuthorizationDecision => $this->decide($request), $requests);
	}
}
