<?php

namespace MediaWiki\Extension\TrendingSearch;

use MediaWiki\Api\ApiBase;
use MediaWiki\Api\ApiFormatBase;
use MediaWiki\Api\ApiMain;
use MediaWiki\Api\ApiResult;

class ApiTrendingSearch extends ApiBase {
	public function __construct(
		ApiMain $main,
		string $moduleName,
		private readonly TrendingSearchStore $store,
	) {
		parent::__construct( $main, $moduleName );
	}

	public function execute(): void {
		$ranking = $this->store->getRanking( $this->getAuthority() );
		ApiResult::setIndexedTagName( $ranking['terms'], 'term' );
		$this->getResult()->addValue( null, 'trendingsearch', $ranking );
	}

	public function getCustomPrinter(): ?ApiFormatBase {
		// Use raw JSON by default and honor a format the caller explicitly requests.
		return $this->getRequest()->getCheck( 'format' ) ? null : $this->getMain()->createPrinterByName( 'json' );
	}

	protected function getExamplesMessages(): array {
		return [ 'action=trendingsearch' => 'apihelp-trendingsearch-example-1' ];
	}
}
