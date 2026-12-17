<?php

namespace MediaWiki\Extension\TrendingSearch;

use MediaWiki\Api\ApiBase;
use MediaWiki\Api\ApiResult;
use MediaWiki\MediaWikiServices;

class ApiTrendingSearch extends ApiBase {
	public function execute() {
		$store = new TrendingSearchStore( MediaWikiServices::getInstance() );
		$ranking = $store->getRanking( $this->getAuthority() );
		ApiResult::setIndexedTagName( $ranking['terms'], 'term' );
		$this->getResult()->addValue( null, 'trendingsearch', $ranking );
	}

	protected function getExamplesMessages(): array {
		return [ 'action=trendingsearch' => 'apihelp-trendingsearch-example-1' ];
	}
}
