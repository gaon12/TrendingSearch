<?php

namespace MediaWiki\Extension\TrendingSearch\Rest;

use MediaWiki\Extension\TrendingSearch\TrendingSearchStore;
use MediaWiki\Rest\Handler;
use MediaWiki\Rest\Response;

class RankingHandler extends Handler {
	public function __construct( private readonly TrendingSearchStore $store ) {
	}

	public function needsWriteAccess(): bool {
		return false;
	}

	public function execute(): Response {
		$response = $this->getResponseFactory()->createJson( [
			'trendingsearch' => $this->store->getRanking( $this->getAuthority() ),
		] );
		// Different viewers may have different page read permissions.
		$response->setHeader( 'Cache-Control', 'private, no-store' );
		return $response;
	}
}
