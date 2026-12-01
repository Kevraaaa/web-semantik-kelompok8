<?php

namespace App\Services;

use UnexpectedValueException;

class JejakFaunaAssistantService
{
    /**
     * @var list<string>
     */
    private const GROUPS = ['Mamalia', 'Burung', 'Reptil', 'Amfibi'];

    private const MAX_LISTED_FAUNA = 8;

    public function __construct(private SparqlService $sparql) {}

    /**
     * @return array{
     *     status: string,
     *     answer: string,
     *     matches: list<array{slug: string, nama: string, nama_ilmiah: ?string}>,
     *     sources: list<array{fauna: string, name: string, url: ?string}>
     * }
     */
    public function answer(string $question): array
    {
        $normalizedQuestion = $this->normalize($question);

        if (mb_strlen($normalizedQuestion) <= 2) {
            return $this->makeResponse(
                'clarification',
                'Pertanyaan terlalu singkat untuk dipahami. Sebutkan nama fauna atau informasi yang ingin dicari, seperti habitat atau makanan.',
            );
        }

        if (preg_match('/\b(endemik|endemis|persebaran|sebaran|lokasi)\b/u', $normalizedQuestion) === 1) {
            return $this->makeResponse(
                'unsupported',
                'Knowledge base yang tersedia belum menyediakan data endemisme atau lokasi persebaran yang dapat dipastikan. Saya tidak akan menyimpulkan informasi tersebut.',
            );
        }

        $intent = $this->detectIntent($normalizedQuestion);
        $searchResult = $this->sparql->pencarianSemantik($question);

        if (! isset($searchResult['data']) || ! is_array($searchResult['data'])) {
            throw new UnexpectedValueException('Semantic search returned an invalid result.');
        }

        $rankedMatches = array_values(array_filter(
            $searchResult['data'],
            static fn (mixed $result): bool => is_array($result) && isset($result['fauna']) && is_array($result['fauna']),
        ));
        $matchedFauna = $this->findExactFauna($normalizedQuestion, $rankedMatches);

        if ($matchedFauna !== null) {
            return $this->answerForFauna($matchedFauna, $intent);
        }

        if ($intent === 'group') {
            return $this->answerForGroup($normalizedQuestion, $rankedMatches);
        }

        if ($rankedMatches !== []) {
            return $this->makeResponse(
                'clarification',
                'Saya belum dapat memastikan spesies yang dimaksud. Sebutkan nama fauna agar saya dapat mencari informasi yang tepat di knowledge base.',
            );
        }

        return $this->makeResponse(
            'not_found',
            'Saya belum menemukan informasi yang cocok di knowledge base Jejak Fauna. Coba tanyakan nama fauna, habitat, makanan, status konservasi, ancaman, atau kelompoknya.',
        );
    }

    private function detectIntent(string $question): string
    {
        if (preg_match('/\b(habitat|tinggal|hidup|tempat)\b/u', $question) === 1) {
            return 'habitat';
        }

        if (preg_match('/\b(makanan|makan|memakan|pakan|diet)\b/u', $question) === 1) {
            return 'food';
        }

        if (preg_match('/\b(status|konservasi|terancam|kritis|rentan)\b/u', $question) === 1) {
            return 'status';
        }

        if (preg_match('/\b(ancaman|ancam)\b/u', $question) === 1) {
            return 'threat';
        }

        if (preg_match('/\b(taksonomi|famili|keluarga)\b/u', $question) === 1) {
            return 'taxonomy';
        }

        if (preg_match('/\b(ciri|karakteristik|karakter|deskripsi)\b/u', $question) === 1) {
            return 'characteristics';
        }

        if ($this->requestedGroup($question) !== null || preg_match('/\b(kelompok|termasuk|jenis)\b/u', $question) === 1) {
            return 'group';
        }

        return 'description';
    }

    /**
     * @param  list<array{fauna: array<string, mixed>}>  $rankedMatches
     * @return array<string, mixed>|null
     */
    private function findExactFauna(string $question, array $rankedMatches): ?array
    {
        foreach ($rankedMatches as $result) {
            $fauna = $result['fauna'];
            $name = $this->normalize((string) ($fauna['nama'] ?? ''));
            $scientificName = $this->normalize((string) ($fauna['nama_ilmiah'] ?? ''));

            if (($name !== '' && str_contains($question, $name))
                || ($scientificName !== '' && str_contains($question, $scientificName))) {
                return $fauna;
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $fauna
     * @return array{
     *     status: string,
     *     answer: string,
     *     matches: list<array{slug: string, nama: string, nama_ilmiah: ?string}>,
     *     sources: list<array{fauna: string, name: string, url: ?string}>
     * }
     */
    private function answerForFauna(array $fauna, string $intent): array
    {
        if ($intent === 'group') {
            $group = (string) ($fauna['kelompok'] ?? '');

            if ($group === '' || $group === 'Lainnya') {
                return $this->notFoundForFauna($fauna, 'kelompok');
            }

            return $this->makeResponse(
                'answered',
                'Menurut knowledge base Jejak Fauna, '.($fauna['nama'] ?? 'Fauna ini').' tercatat dalam kelompok '.$group.'.',
                [$fauna],
            );
        }

        $property = match ($intent) {
            'habitat' => ['habitat', 'habitat'],
            'food' => ['makanan', 'makanan'],
            'status' => ['status_iucn', 'status konservasi'],
            'threat' => ['ancaman', 'ancaman'],
            'taxonomy' => ['taksonomi', 'taksonomi'],
            default => ['deskripsi', 'deskripsi'],
        };
        [$field, $label] = $property;
        $value = $this->formatValue($fauna[$field] ?? null);

        if ($value === '') {
            return $this->notFoundForFauna($fauna, $label);
        }

        $name = (string) ($fauna['nama'] ?? 'Fauna ini');
        $scientificName = trim((string) ($fauna['nama_ilmiah'] ?? ''));
        $scientificLabel = $scientificName === '' ? '' : ' ('.$scientificName.')';

        if ($intent === 'characteristics') {
            $answer = 'Deskripsi yang tercatat di knowledge base untuk '.$name.$scientificLabel.': '.$value;
        } elseif ($intent === 'description') {
            $answer = 'Menurut knowledge base Jejak Fauna, '.$name.$scientificLabel.': '.$value;
        } else {
            $answer = 'Menurut knowledge base Jejak Fauna, '.$label.' '.$name.' adalah '.$value.'.';
        }

        return $this->makeResponse('answered', $answer, [$fauna]);
    }

    /**
     * @param  list<array{fauna: array<string, mixed>}>  $rankedMatches
     * @return array{
     *     status: string,
     *     answer: string,
     *     matches: list<array{slug: string, nama: string, nama_ilmiah: ?string}>,
     *     sources: list<array{fauna: string, name: string, url: ?string}>
     * }
     */
    private function answerForGroup(string $question, array $rankedMatches): array
    {
        $group = $this->requestedGroup($question);

        if ($group === null) {
            foreach ($rankedMatches as $result) {
                $candidateGroup = (string) ($result['fauna']['kelompok'] ?? '');

                if (in_array($candidateGroup, self::GROUPS, true)) {
                    $group = $candidateGroup;
                    break;
                }
            }
        }

        if ($group === null) {
            return $this->makeResponse(
                'not_found',
                'Saya belum dapat memastikan kelompok fauna yang dimaksud dari data yang cocok.',
            );
        }

        $fauna = array_values(array_map(
            static fn (array $result): array => $result['fauna'],
            array_filter(
                $rankedMatches,
                static fn (array $result): bool => ($result['fauna']['kelompok'] ?? null) === $group,
            ),
        ));

        if ($fauna === []) {
            return $this->makeResponse(
                'not_found',
                'Saya belum menemukan fauna dalam kelompok '.$group.' pada hasil pencarian knowledge base.',
            );
        }

        $listedFauna = array_slice($fauna, 0, self::MAX_LISTED_FAUNA);
        $names = array_map(static fn (array $item): string => (string) ($item['nama'] ?? 'Fauna'), $listedFauna);
        $answer = 'Dalam knowledge base Jejak Fauna, fauna yang tercatat sebagai '.$group.' antara lain: '.implode(', ', $names).'.';
        $remainingCount = count($fauna) - count($listedFauna);

        if ($remainingCount > 0) {
            $answer .= ' Masih ada '.$remainingCount.' hasil lain yang sesuai.';
        }

        return $this->makeResponse('answered', $answer, $listedFauna);
    }

    /**
     * @param  array<string, mixed>  $fauna
     * @return array{
     *     status: string,
     *     answer: string,
     *     matches: list<array{slug: string, nama: string, nama_ilmiah: ?string}>,
     *     sources: list<array{fauna: string, name: string, url: ?string}>
     * }
     */
    private function notFoundForFauna(array $fauna, string $property): array
    {
        return $this->makeResponse(
            'not_found',
            'Knowledge base belum memuat informasi '.$property.' untuk '.($fauna['nama'] ?? 'fauna yang dimaksud').'.',
            [$fauna],
        );
    }

    /**
     * @param  list<array<string, mixed>>  $fauna
     * @return array{
     *     status: string,
     *     answer: string,
     *     matches: list<array{slug: string, nama: string, nama_ilmiah: ?string}>,
     *     sources: list<array{fauna: string, name: string, url: ?string}>
     * }
     */
    private function makeResponse(string $status, string $answer, array $fauna = []): array
    {
        $fauna = array_values(array_filter($fauna, static fn (array $item): bool => isset($item['nama'])));
        $sources = [];

        foreach ($fauna as $item) {
            $name = (string) $item['nama'];
            $sources[] = ['fauna' => $name, 'name' => 'Knowledge base Jejak Fauna', 'url' => null];

            foreach ([
                'url_iucn' => 'IUCN Red List',
                'wikidata' => 'Wikidata',
            ] as $field => $sourceName) {
                $url = $item[$field] ?? null;
                $scheme = is_string($url) ? parse_url($url, PHP_URL_SCHEME) : null;

                if (is_string($url) && filter_var($url, FILTER_VALIDATE_URL) && in_array($scheme, ['http', 'https'], true)) {
                    $sources[] = ['fauna' => $name, 'name' => $sourceName, 'url' => $url];
                }
            }
        }

        return [
            'status' => $status,
            'answer' => $answer,
            'matches' => array_map(
                static fn (array $item): array => [
                    'slug' => (string) ($item['slug'] ?? ''),
                    'nama' => (string) $item['nama'],
                    'nama_ilmiah' => isset($item['nama_ilmiah']) ? (string) $item['nama_ilmiah'] : null,
                ],
                $fauna,
            ),
            'sources' => $sources,
        ];
    }

    private function requestedGroup(string $question): ?string
    {
        foreach (self::GROUPS as $group) {
            if (str_contains($question, mb_strtolower($group))) {
                return $group;
            }
        }

        return null;
    }

    private function formatValue(mixed $value): string
    {
        if (is_array($value)) {
            $values = array_filter($value, static fn (mixed $item): bool => is_string($item) && $item !== '');

            return implode(', ', $values);
        }

        return is_string($value) ? trim($value) : '';
    }

    private function normalize(string $value): string
    {
        $normalized = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', mb_strtolower($value));

        return trim(preg_replace('/\s+/u', ' ', $normalized ?? ''));
    }
}
