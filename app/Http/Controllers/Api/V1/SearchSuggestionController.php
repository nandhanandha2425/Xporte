<?php

namespace App\Http\Controllers\Api\V1;

use App\Domain\Catalog\ProductFilters;
use App\Domain\Catalog\ProductSearch;
use App\Http\Resources\Api\V1\SuggestionsResource;
use Illuminate\Http\Request;

/**
 * GET /api/v1/search/suggest?q=…&category=…: products, categories and suppliers whose names match what a customer
 * is typing, within a category when one is chosen. Fewer than two characters return empty lists.
 */
final class SearchSuggestionController
{
    public function __invoke(Request $request, ProductSearch $search): SuggestionsResource
    {
        // The same cleaning as the listing filters: control characters removed and the text shortened.
        $filters = ProductFilters::fromQuery($request->query(), withPrices: false);

        return new SuggestionsResource($search->suggest($filters->search, $search->category($filters->category)));
    }
}
