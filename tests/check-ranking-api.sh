#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 || $# -gt 2 ]]; then
  echo 'Usage: bash tests/check-ranking-api.sh WIKI_URL [EXPECTED_TITLE]' >&2
  exit 1
fi

base_url="${1%/}"
expected_title="${2-}"

for path in '/rest.php/trendingsearch/v1/ranking' '/api.php?action=trendingsearch'; do
  response=$(curl --fail --silent --show-error --max-time 15 --write-out $'\n%{content_type}' "$base_url$path")
  if [[ "${response##*$'\n'}" != application/json* ]]; then
    echo "Expected a JSON response from $path" >&2
    exit 1
  fi
  printf '%s' "${response%$'\n'*}" | php -r '
    $expectedTerms = $argv[1] === "" ? [] : [ $argv[1] ];
    $result = json_decode( stream_get_contents( STDIN ), true, 512, JSON_THROW_ON_ERROR );
    $ranking = $result["trendingsearch"] ?? [];
    if ( ( $ranking["terms"] ?? null ) !== $expectedTerms || !is_int( $ranking["refreshIn"] ?? null )
      || $ranking["refreshIn"] < 1
    ) {
      throw new RuntimeException( "Unexpected ranking: " . json_encode( $result ) );
    }
  ' "$expected_title"
done

content_type=$(curl --fail --silent --show-error --max-time 15 --output /dev/null \
  --write-out '%{content_type}' "$base_url/api.php?action=trendingsearch&format=jsonfm")
if [[ "$content_type" != text/html* ]]; then
  echo 'Expected HTML when the caller explicitly requests format=jsonfm' >&2
  exit 1
fi

echo 'Ranking API checks passed.'
