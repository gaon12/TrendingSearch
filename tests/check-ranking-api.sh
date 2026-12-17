#!/usr/bin/env bash
set -euo pipefail

if [[ $# -lt 1 ]]; then
  echo 'Usage: bash tests/check-ranking-api.sh WIKI_URL [EXPECTED_TITLE ...]' >&2
  exit 1
fi

base_url="${1%/}"
shift
expected_source="${EXPECTED_RANKING_SOURCE:-views}"

for path in '/rest.php/trendingsearch/v1/ranking' '/api.php?action=trendingsearch'; do
  response=$(curl --fail --silent --show-error --max-time 15 --write-out $'\n%{content_type}' "$base_url$path")
  if [[ "${response##*$'\n'}" != application/json* ]]; then
    echo "Expected a JSON response from $path" >&2
    exit 1
  fi
  printf '%s' "${response%$'\n'*}" | php -r '
    $expectedTerms = array_slice( $argv, 2 );
    $result = json_decode( stream_get_contents( STDIN ), true, 512, JSON_THROW_ON_ERROR );
    $ranking = $result["trendingsearch"] ?? [];
    if ( ( $ranking["terms"] ?? null ) !== $expectedTerms || ( $ranking["source"] ?? null ) !== $argv[1]
      || !is_int( $ranking["refreshIn"] ?? null )
      || $ranking["refreshIn"] < 1
    ) {
      throw new RuntimeException( "Unexpected ranking: " . json_encode( $result ) );
    }
  ' "$expected_source" "$@"
done

content_type=$(curl --fail --silent --show-error --max-time 15 --output /dev/null \
  --write-out '%{content_type}' "$base_url/api.php?action=trendingsearch&format=jsonfm")
if [[ "$content_type" != text/html* ]]; then
  echo 'Expected HTML when the caller explicitly requests format=jsonfm' >&2
  exit 1
fi

echo 'Ranking API checks passed.'
