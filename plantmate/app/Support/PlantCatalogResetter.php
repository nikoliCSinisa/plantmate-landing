<?php

namespace App\Support;

use App\Models\Plant;
use App\Models\PlantSynonym;
use Illuminate\Support\Facades\DB;

class PlantCatalogResetter
{
    /**
     * @return array<string, int>
     */
    public function reset(bool $seedExamples = true): array
    {
        return DB::transaction(function () use ($seedExamples) {
            $cleared = [
                'plantings' => DB::table('plantings')->count(),
                'garden_plant_library' => DB::table('garden_plant_library')->count(),
                'plant_synonyms' => DB::table('plant_synonyms')->count(),
                'plants' => DB::table('plants')->count(),
            ];

            DB::table('garden_plant_library')->delete();
            DB::table('plantings')->delete();
            DB::table('plant_synonyms')->delete();
            DB::table('plants')->delete();

            return [
                ...$cleared,
                'seeded_plants' => $seedExamples ? $this->seedStarterCatalog() : 0,
            ];
        });
    }

    public function seedMinimalExamples(): int
    {
        return $this->seedStarterCatalog();
    }

    public function seedStarterCatalog(): int
    {
        foreach ($this->starterCatalog() as $plantData) {
            $plant = $this->upsertStarterPlant($plantData);
            $this->upsertStarterSynonym($plant, $plantData);

            foreach (($plantData['aliases'] ?? []) as $alias) {
                $this->upsertStarterAlias(
                    $plant,
                    $alias['display_name'],
                    $alias['alias_type'] ?? 'regional_name',
                );
            }
        }

        return count($this->starterCatalog());
    }

    private function upsertStarterPlant(array $plantData): Plant
    {
        $latinName = mb_strtolower($plantData['latin_name']);
        $canonicalName = $plantData['canonical_name'];

        $plant = Plant::query()
            ->whereRaw('LOWER(latin_name) = ?', [$latinName])
            ->first();

        if (!$plant) {
            $plant = Plant::query()
                ->where('normalized_name', Plant::normalizeName($canonicalName))
                ->first();
        }

        $plant ??= new Plant();

        $existingSource = $plant->source;
        $existingExternalId = $plant->external_id;

        $plant->fill([
            'name' => $canonicalName,
            'latin_name' => $plantData['latin_name'],
            'category' => $plantData['category'],
            'description' => $plantData['description'],
            'sun_requirement' => $plantData['sun_requirement'],
            'water_requirement' => $plantData['water_requirement'],
            'soil_preference' => $plantData['soil_preference'],
            'companion_good' => $plantData['companion_good'],
            'companion_bad' => $plantData['companion_bad'],
            'rotation_family' => $plantData['rotation_family'],
            'sowing_months' => $this->serializeMonthList($plantData['sowing_months']),
            'harvest_months' => $this->serializeMonthList($plantData['harvest_months']),
            'harvest_timing' => $plantData['harvest_timing'],
            'common_pests' => $this->serializeList($plantData['common_pests']),
            'common_diseases' => $this->serializeList($plantData['common_diseases']),
            'fertilization_notes' => $plantData['fertilization_notes'],
            'source' => $existingSource ?: 'seed',
            'external_id' => $existingExternalId,
        ]);

        $plant->save();

        return $plant->fresh();
    }

    private function upsertStarterSynonym(Plant $plant, array $plantData): void
    {
        $displayName = trim((string) $plantData['display_name']);
        $localName = PlantSynonym::normalizeLocalName($displayName);
        $searchName = PlantSynonym::normalizeName($displayName);
        $providerSearchName = PlantSynonym::normalizeName($plantData['latin_name']);

        $synonym = PlantSynonym::query()
            ->where('local_name', $localName)
            ->where('search_name', $searchName)
            ->first();

        $synonym ??= new PlantSynonym();

        $synonym->fill([
            'plant_id' => $plant->id,
            'local_name' => $localName,
            'search_name' => $searchName,
            'provider_search_name' => $providerSearchName,
            'display_name' => $displayName,
            'alias_type' => 'local_name',
            'source' => 'seed',
            'language' => 'sr',
        ]);

        $synonym->save();
    }

    private function upsertStarterAlias(Plant $plant, string $displayName, string $aliasType = 'regional_name'): void
    {
        $normalizedLocalName = PlantSynonym::normalizeName($displayName);
        $storedLocalName = PlantSynonym::normalizeLocalName($displayName);

        if ($normalizedLocalName === '') {
            return;
        }

        PlantSynonym::query()->updateOrCreate(
            [
                'plant_id' => $plant->id,
                'local_name' => $storedLocalName,
            ],
            [
                'search_name' => $normalizedLocalName,
                'provider_search_name' => PlantSynonym::normalizeName($plant->latin_name ?: $plant->name),
                'display_name' => $displayName,
                'alias_type' => $aliasType,
                'source' => 'seed',
                'language' => 'sr',
            ],
        );
    }

    private function serializeMonthList(array $months): string
    {
        return implode(',', array_map(static fn (int $month) => (string) $month, $months));
    }

    private function serializeList(array $items): string
    {
        return json_encode(array_values($items), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * @return array<int, array<string, mixed>>
     */
    private function starterCatalog(): array
    {
        return [
            [
                'canonical_name' => 'Solanum lycopersicum',
                'latin_name' => 'Solanum lycopersicum',
                'display_name' => 'Paradajz',
                'category' => 'Povrce',
                'description' => 'Toploljubiva plodovita kultura kojoj prijaju sunce, oslonac i ravnomerna vlaga tokom cele sezone.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Umereno i ravnomerno zalivanje',
                'soil_preference' => 'Plodno, dobro drenirano zemljište',
                'companion_good' => ['Bosiljak', 'Šargarepa', 'Crni luk'],
                'companion_bad' => ['Krompir', 'Kupus'],
                'rotation_family' => 'Solanaceae',
                'sowing_months' => [3, 4, 5],
                'harvest_months' => [7, 8, 9],
                'harvest_timing' => 'Oko 80-100 dana od rasađivanja.',
                'common_pests' => ['Lisne vaši', 'Bela mušica'],
                'common_diseases' => ['Plamenjača', 'Pegavost lista'],
                'fertilization_notes' => 'Prija mu zreo kompost pre sadnje i blaga prihrana kada krene jače cvetanje.',
            ],
            [
                'canonical_name' => 'Capsicum annuum',
                'latin_name' => 'Capsicum annuum',
                'display_name' => 'Paprika',
                'category' => 'Povrce',
                'description' => 'Toploljubiva kultura koja najbolje uspeva uz stabilnu toplotu, dosta svetla i ravnomernu vlagu.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Redovno, bez preplavljivanja',
                'soil_preference' => 'Plodno, dobro drenirano zemljište',
                'companion_good' => ['Bosiljak', 'Crni luk', 'Šargarepa'],
                'companion_bad' => ['Komorač'],
                'rotation_family' => 'Solanaceae',
                'sowing_months' => [4, 5],
                'harvest_months' => [7, 8, 9],
                'harvest_timing' => 'Oko 70-90 dana od rasađivanja.',
                'common_pests' => ['Lisne vaši', 'Tripsi'],
                'common_diseases' => ['Pegavost lista', 'Trulež ploda'],
                'fertilization_notes' => 'Najviše joj prija umerena prihrana tokom formiranja plodova, bez viška azota.',
            ],
            [
                'canonical_name' => 'Solanum tuberosum',
                'latin_name' => 'Solanum tuberosum',
                'display_name' => 'Krompir',
                'category' => 'Povrce',
                'description' => 'Osnovna krtolasta kultura za rastresite i hranljive leje sa redovnim zagrtanjem.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Umereno zalivanje',
                'soil_preference' => 'Rastresito i hranljivo zemljište',
                'companion_good' => ['Pasulj', 'Kupus', 'Grašak'],
                'companion_bad' => ['Paradajz', 'Krastavac', 'Tikvica'],
                'rotation_family' => 'Solanaceae',
                'sowing_months' => [3, 4],
                'harvest_months' => [6, 7, 8],
                'harvest_timing' => 'Oko 90-120 dana.',
                'common_pests' => ['Zlatica', 'Lisne vaši'],
                'common_diseases' => ['Plamenjača', 'Crna noga'],
                'fertilization_notes' => 'Prija mu zreli kompost pre sadnje; izbegavaj previše svežeg azota.',
            ],
            [
                'canonical_name' => 'Ocimum basilicum',
                'latin_name' => 'Ocimum basilicum',
                'display_name' => 'Bosiljak',
                'category' => 'Začin',
                'description' => 'Mirisna začinska kultura koja voli toplotu, svetlo i redovno skidanje vrhova.',
                'sun_requirement' => 'Puno sunca do blage polusenke',
                'water_requirement' => 'Umereno zalivanje bez zadržavanja vode',
                'soil_preference' => 'Lagano i propusno zemljište',
                'companion_good' => ['Paradajz', 'Paprika'],
                'companion_bad' => [],
                'rotation_family' => 'Lamiaceae',
                'sowing_months' => [4, 5, 6],
                'harvest_months' => [6, 7, 8, 9],
                'harvest_timing' => 'Prvi listovi za berbu za 30-50 dana.',
                'common_pests' => ['Lisne vaši'],
                'common_diseases' => ['Trulež korena pri preteranom zalivanju'],
                'fertilization_notes' => 'Dovoljna je blaga prihrana; previše azota daje mnogo lista i slabiji miris.',
            ],
            [
                'canonical_name' => 'Daucus carota',
                'latin_name' => 'Daucus carota',
                'display_name' => 'Šargarepa',
                'aliases' => [
                    ['display_name' => 'Mrkva', 'alias_type' => 'regional_name'],
                    ['display_name' => 'Carrot', 'alias_type' => 'common_name'],
                ],
                'category' => 'Povrce',
                'description' => 'Korenasta kultura koja traži duboko i rastresito zemljište bez svežeg stajnjaka.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Umereno i ravnomerno zalivanje',
                'soil_preference' => 'Duboko, peskovito i rastresito zemljište',
                'companion_good' => ['Crni luk', 'Paradajz', 'Zelena salata'],
                'companion_bad' => ['Cvekla'],
                'rotation_family' => 'Apiaceae',
                'sowing_months' => [3, 4, 5],
                'harvest_months' => [6, 7, 8, 9],
                'harvest_timing' => '60-80 dana za mladu šargarepu, duže za punu veličinu.',
                'common_pests' => ['Šargarepina muva'],
                'common_diseases' => ['Pegavost lista'],
                'fertilization_notes' => 'Rastresita zemlja joj je važnija od jake prihrane; izbegavaj svež stajnjak.',
            ],
            [
                'canonical_name' => 'Cucumis sativus',
                'latin_name' => 'Cucumis sativus',
                'display_name' => 'Krastavac',
                'category' => 'Povrce',
                'description' => 'Brzorastuća kultura kojoj prijaju toplota, vlaga i redovno branje plodova.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Često i ujednačeno zalivanje',
                'soil_preference' => 'Rahlo, humusno zemljište',
                'companion_good' => ['Pasulj', 'Grašak', 'Rotkvica'],
                'companion_bad' => ['Krompir'],
                'rotation_family' => 'Cucurbitaceae',
                'sowing_months' => [4, 5],
                'harvest_months' => [6, 7, 8],
                'harvest_timing' => 'Oko 50-70 dana.',
                'common_pests' => ['Lisne vaši', 'Grinje'],
                'common_diseases' => ['Pepelnica'],
                'fertilization_notes' => 'Prija mu kompost ili blaga organska prihrana kada krene više cvetova.',
            ],
            [
                'canonical_name' => 'Cucurbita pepo',
                'latin_name' => 'Cucurbita pepo',
                'display_name' => 'Tikvica',
                'category' => 'Povrce',
                'description' => 'Bujna letnja kultura koja brzo raste kada ima dovoljno toplote, vode i prostora.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Umereno do redovno zalivanje',
                'soil_preference' => 'Bogato, rastresito zemljište',
                'companion_good' => ['Pasulj', 'Kukuruz', 'Rotkvica'],
                'companion_bad' => ['Krompir'],
                'rotation_family' => 'Cucurbitaceae',
                'sowing_months' => [4, 5],
                'harvest_months' => [6, 7, 8, 9],
                'harvest_timing' => 'Oko 45-60 dana.',
                'common_pests' => ['Lisne vaši'],
                'common_diseases' => ['Pepelnica'],
                'fertilization_notes' => 'Zemljište bogato kompostom i blaga prihrana tokom berbe obično su dovoljni.',
            ],
            [
                'canonical_name' => 'Solanum melongena',
                'latin_name' => 'Solanum melongena',
                'display_name' => 'Patlidžan',
                'category' => 'Povrce',
                'description' => 'Toploljubiva kultura duže sezone koja traži mnogo svetla, toplote i stabilnu vlagu.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Redovno, bez preplavljivanja',
                'soil_preference' => 'Plodno i dobro drenirano zemljište',
                'companion_good' => ['Bosiljak', 'Paprika', 'Pasulj'],
                'companion_bad' => ['Krompir'],
                'rotation_family' => 'Solanaceae',
                'sowing_months' => [4, 5],
                'harvest_months' => [7, 8, 9],
                'harvest_timing' => 'Oko 80-100 dana od rasađivanja.',
                'common_pests' => ['Lisne vaši', 'Grinje'],
                'common_diseases' => ['Pepelnica', 'Verticilioza'],
                'fertilization_notes' => 'Prija mu blaga ali redovna prihrana tokom formiranja plodova.',
            ],
            [
                'canonical_name' => 'Lactuca sativa',
                'latin_name' => 'Lactuca sativa',
                'display_name' => 'Zelena salata',
                'category' => 'Povrce',
                'description' => 'Brza lisnata kultura za proleće i jesen koja voli svežije uslove i stalnu vlagu.',
                'sun_requirement' => 'Sunce do polusenke',
                'water_requirement' => 'Često blago zalivanje',
                'soil_preference' => 'Vlažno, humusno zemljište',
                'companion_good' => ['Rotkvica', 'Šargarepa', 'Crni luk'],
                'companion_bad' => ['Peršun'],
                'rotation_family' => 'Asteraceae',
                'sowing_months' => [3, 4, 5, 8, 9],
                'harvest_months' => [4, 5, 6, 9, 10],
                'harvest_timing' => '30-60 dana, zavisno od tipa salate.',
                'common_pests' => ['Puževi', 'Lisne vaši'],
                'common_diseases' => ['Trulež vrata korena'],
                'fertilization_notes' => 'Najviše joj prija blago hranljivo zemljište bez velikih oscilacija u vlazi.',
            ],
            [
                'canonical_name' => 'Allium cepa',
                'latin_name' => 'Allium cepa',
                'display_name' => 'Crni luk',
                'category' => 'Povrce',
                'description' => 'Pouzdana kultura za osunčane leje koja traži uredno i propusno zemljište.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Umereno zalivanje',
                'soil_preference' => 'Propusno zemljište bez zadržavanja vode',
                'companion_good' => ['Šargarepa', 'Cvekla', 'Zelena salata'],
                'companion_bad' => ['Pasulj', 'Grašak'],
                'rotation_family' => 'Amaryllidaceae',
                'sowing_months' => [2, 3, 4],
                'harvest_months' => [7, 8],
                'harvest_timing' => 'Oko 90-120 dana.',
                'common_pests' => ['Lukova muva'],
                'common_diseases' => ['Plamenjača luka'],
                'fertilization_notes' => 'Ne voli višak svežeg azota; važnije je stabilno i čisto zemljište.',
            ],
            [
                'canonical_name' => 'Allium sativum',
                'latin_name' => 'Allium sativum',
                'display_name' => 'Beli luk',
                'category' => 'Povrce',
                'description' => 'Aromatična kultura pogodna za ivice leja i mešovitu sadnju.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Umereno zalivanje',
                'soil_preference' => 'Lako i dobro drenirano zemljište',
                'companion_good' => ['Paradajz', 'Paprika', 'Šargarepa'],
                'companion_bad' => ['Pasulj', 'Grašak'],
                'rotation_family' => 'Amaryllidaceae',
                'sowing_months' => [2, 3, 10, 11],
                'harvest_months' => [6, 7],
                'harvest_timing' => 'Oko 7-8 meseci od jesenje sadnje ili 4-5 od prolećne.',
                'common_pests' => ['Lukova muva'],
                'common_diseases' => ['Bela trulež'],
                'fertilization_notes' => 'Prija mu blago hranljivo zemljište bez kasne azotne prihrane.',
            ],
            [
                'canonical_name' => 'Pisum sativum',
                'latin_name' => 'Pisum sativum',
                'display_name' => 'Grašak',
                'category' => 'Povrce',
                'description' => 'Rana mahunarka koja voli svežije uslove i lepo koristi oslonac dok raste.',
                'sun_requirement' => 'Sunce do blage polusenke',
                'water_requirement' => 'Umereno, bez isušivanja',
                'soil_preference' => 'Rahlo zemljište srednje hranljivosti',
                'companion_good' => ['Šargarepa', 'Rotkvica', 'Krastavac'],
                'companion_bad' => ['Crni luk', 'Beli luk'],
                'rotation_family' => 'Fabaceae',
                'sowing_months' => [2, 3, 4],
                'harvest_months' => [5, 6],
                'harvest_timing' => 'Oko 60-70 dana.',
                'common_pests' => ['Crne lisne vaši'],
                'common_diseases' => ['Pepelnica pred kraj sezone'],
                'fertilization_notes' => 'Obično mu ne treba jaka prihrana; višak azota tera list na račun mahuna.',
            ],
            [
                'canonical_name' => 'Phaseolus vulgaris',
                'latin_name' => 'Phaseolus vulgaris',
                'display_name' => 'Pasulj',
                'aliases' => [
                    ['display_name' => 'Boranija', 'alias_type' => 'usage_name'],
                    ['display_name' => 'Bean', 'alias_type' => 'common_name'],
                ],
                'category' => 'Povrce',
                'description' => 'Mahunarka koja lepo popunjava leje i traži toplije zemljište od graška.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Umereno, posebno tokom cvetanja',
                'soil_preference' => 'Rahlo zemljište srednje hranljivosti',
                'companion_good' => ['Krompir', 'Krastavac', 'Kupus'],
                'companion_bad' => ['Crni luk', 'Beli luk'],
                'rotation_family' => 'Fabaceae',
                'sowing_months' => [4, 5, 6],
                'harvest_months' => [7, 8, 9],
                'harvest_timing' => 'Oko 50-70 dana za mlade mahune.',
                'common_pests' => ['Crne lisne vaši'],
                'common_diseases' => ['Antraknoza'],
                'fertilization_notes' => 'Ne traži tešku prihranu; previše azota često tera list umesto mahuna.',
            ],
            [
                'canonical_name' => 'Brassica oleracea',
                'latin_name' => 'Brassica oleracea',
                'display_name' => 'Kupus',
                'category' => 'Povrce',
                'description' => 'Lisnata kultura koja traži hranljivo zemljište, vlagu i malo više prostora.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Redovno zalivanje',
                'soil_preference' => 'Plodno, vlažno zemljište',
                'companion_good' => ['Krompir', 'Cvekla', 'Pasulj'],
                'companion_bad' => ['Paradajz', 'Rotkvica'],
                'rotation_family' => 'Brassicaceae',
                'sowing_months' => [3, 4, 7, 8],
                'harvest_months' => [6, 7, 8, 9, 10],
                'harvest_timing' => '60-120 dana, zavisno od sorte.',
                'common_pests' => ['Kupusna bela leptirica', 'Lisne vaši'],
                'common_diseases' => ['Kupusna kila'],
                'fertilization_notes' => 'Voli hranljivo zemljište i blagu dopunu tokom rasta ako listovi počnu da blede.',
            ],
            [
                'canonical_name' => 'Petroselinum crispum',
                'latin_name' => 'Petroselinum crispum',
                'display_name' => 'Peršun',
                'category' => 'Povrce',
                'description' => 'Spora ali zahvalna lisnata i korenska kultura koja voli ujednačenu vlagu.',
                'sun_requirement' => 'Sunce do blage polusenke',
                'water_requirement' => 'Umereno i redovno',
                'soil_preference' => 'Duboko, rastresito i humusno zemljište',
                'companion_good' => ['Paradajz', 'Crni luk', 'Rotkvica'],
                'companion_bad' => ['Zelena salata'],
                'rotation_family' => 'Apiaceae',
                'sowing_months' => [3, 4, 5],
                'harvest_months' => [6, 7, 8, 9, 10],
                'harvest_timing' => '70-90 dana do ozbiljnije berbe lista ili korena.',
                'common_pests' => ['Lisne vaši'],
                'common_diseases' => ['Pegavost lista'],
                'fertilization_notes' => 'Dovoljna je blaga organska osnova i ravnomerna vlaga tokom nicanja.',
            ],
            [
                'canonical_name' => 'Apium graveolens',
                'latin_name' => 'Apium graveolens',
                'display_name' => 'Celer',
                'category' => 'Povrce',
                'description' => 'Kultura duže sezone koja najbolje uspeva uz bogato zemljište i stalnu vlagu.',
                'sun_requirement' => 'Sunce do blage polusenke',
                'water_requirement' => 'Redovno i obilnije zalivanje',
                'soil_preference' => 'Humusno i stalno vlažno zemljište',
                'companion_good' => ['Kupus', 'Pasulj', 'Crni luk'],
                'companion_bad' => ['Krompir'],
                'rotation_family' => 'Apiaceae',
                'sowing_months' => [3, 4, 5],
                'harvest_months' => [8, 9, 10],
                'harvest_timing' => '100-140 dana, zavisno od tipa celera.',
                'common_pests' => ['Lisne vaši', 'Celerova muva'],
                'common_diseases' => ['Pegavost lista'],
                'fertilization_notes' => 'Voli bogato zemljište i postepenu organsku prihranu tokom rasta.',
            ],
            [
                'canonical_name' => 'Raphanus sativus',
                'latin_name' => 'Raphanus sativus',
                'display_name' => 'Rotkvica',
                'category' => 'Povrce',
                'description' => 'Brza kultura za popunjavanje prostora između većih biljaka i kratke prolećne useve.',
                'sun_requirement' => 'Sunce do polusenke',
                'water_requirement' => 'Redovno blago zalivanje',
                'soil_preference' => 'Lagano i rastresito zemljište',
                'companion_good' => ['Krastavac', 'Zelena salata', 'Grašak'],
                'companion_bad' => ['Kupus'],
                'rotation_family' => 'Brassicaceae',
                'sowing_months' => [3, 4, 5, 8, 9],
                'harvest_months' => [4, 5, 6, 9, 10],
                'harvest_timing' => 'Oko 25-40 dana.',
                'common_pests' => ['Buve na listu'],
                'common_diseases' => ['Plamenjača lišća'],
                'fertilization_notes' => 'Najčešće joj nije potrebna dodatna prihrana ako je zemlja već rahla i uredna.',
            ],
            [
                'canonical_name' => 'Spinacia oleracea',
                'latin_name' => 'Spinacia oleracea',
                'display_name' => 'Spanać',
                'category' => 'Povrce',
                'description' => 'Brza lisnata kultura za svežiji deo sezone koja traži ravnomernu vlagu.',
                'sun_requirement' => 'Sunce do polusenke',
                'water_requirement' => 'Redovno i blago zalivanje',
                'soil_preference' => 'Humusno i vlažno zemljište',
                'companion_good' => ['Rotkvica', 'Zelena salata', 'Jagoda'],
                'companion_bad' => ['Blitva'],
                'rotation_family' => 'Amaranthaceae',
                'sowing_months' => [3, 4, 8, 9],
                'harvest_months' => [4, 5, 6, 9, 10],
                'harvest_timing' => 'Oko 35-50 dana do prve ozbiljnije berbe.',
                'common_pests' => ['Lisne vaši', 'Puževi'],
                'common_diseases' => ['Plamenjača spanaća'],
                'fertilization_notes' => 'Voli stabilnu vlagu i blago hranljivo zemljište bogato organskom materijom.',
            ],
            [
                'canonical_name' => 'Beta vulgaris subsp. vulgaris',
                'latin_name' => 'Beta vulgaris subsp. vulgaris',
                'display_name' => 'Blitva',
                'category' => 'Povrce',
                'description' => 'Otporna lisnata kultura za dugu i postepenu berbu tokom sezone.',
                'sun_requirement' => 'Sunce do polusenke',
                'water_requirement' => 'Umereno i redovno',
                'soil_preference' => 'Hranljivo, vlažno zemljište',
                'companion_good' => ['Crni luk', 'Kupus', 'Zelena salata'],
                'companion_bad' => ['Spanać'],
                'rotation_family' => 'Amaranthaceae',
                'sowing_months' => [3, 4, 5],
                'harvest_months' => [5, 6, 7, 8, 9],
                'harvest_timing' => 'Oko 50-60 dana do prvih listova.',
                'common_pests' => ['Puževi'],
                'common_diseases' => ['Pegavost lista'],
                'fertilization_notes' => 'Prija joj blaga prihrana posle prvih berbi da bi nastavila da daje nove listove.',
            ],
            [
                'canonical_name' => 'Zea mays',
                'latin_name' => 'Zea mays',
                'display_name' => 'Kukuruz',
                'category' => 'Povrce',
                'description' => 'Visoka letnja kultura koja najbolje uspeva kada ima dosta sunca, hrane i prostora.',
                'sun_requirement' => 'Puno sunca',
                'water_requirement' => 'Redovno, posebno tokom nalivanja klipa',
                'soil_preference' => 'Duboko i plodno zemljište',
                'companion_good' => ['Pasulj', 'Tikvica', 'Krastavac'],
                'companion_bad' => ['Paradajz'],
                'rotation_family' => 'Poaceae',
                'sowing_months' => [4, 5],
                'harvest_months' => [8, 9],
                'harvest_timing' => '70-100 dana, zavisno od tipa.',
                'common_pests' => ['Kukuruzni plamenac'],
                'common_diseases' => ['Rđa kukuruza'],
                'fertilization_notes' => 'Voli zemljište sa dovoljno organske materije i ravnomernu prihranu na početku rasta.',
            ],
        ];
    }
}
