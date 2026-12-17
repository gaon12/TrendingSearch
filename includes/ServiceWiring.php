<?php

use MediaWiki\Extension\TrendingSearch\TrendingSearchStore;
use MediaWiki\MediaWikiServices;

return [
	'TrendingSearch.Store' => static fn ( MediaWikiServices $services ): TrendingSearchStore =>
		new TrendingSearchStore( $services ),
];
