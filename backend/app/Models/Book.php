<?php

namespace App\Models;

use Database\Factories\BookFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

// user_id and status are not fillable: they are set by our code, never by the request.
/**
 * Not a column: the catalogue selects it and the detail page sets it (km to the viewer, null without a location).
 *
 * @property float|string|null $distance_km
 */
#[Fillable([
    'title',
    'author',
    'isbn',
    'language_id',
    'publisher',
    'publication_year',
    'publication_place',
    'page_count',
    'cover_url',
    'binding_type_id',
    'condition_id',
    'dimensions',
    'weight',
    'edition_name',
    'notes',
    'is_donation',
])]
class Book extends Model
{
    /** @use HasFactory<BookFactory> */
    use HasFactory;

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'is_donation' => 'boolean',
            'weight' => 'decimal:2',
            'publication_year' => 'integer',
            'page_count' => 'integer',
        ];
    }

    /**
     * Everything CatalogBookResource shows, preloaded: the book's lists and its owner with their published
     * ratings, exchanges and blocked_by_me (PublicUserResource). A page of 20 books is then a fixed number
     * of queries, not several per book. Used by the catalogue, «Mi biblioteca» and the admin list.
     *
     * @param  User|null  $viewer  the logged-in user, for blocked_by_me (null for a visitor)
     */
    public function scopeWithCardRelations(Builder $query, ?User $viewer): void
    {
        $query->with([
            'categories',
            'defects',
            'language',
            'bindingType',
            'condition',
            'photos',
            'user' => fn ($owner) => $owner
                ->with('languages')
                ->withAvg('publishedRatingsReceived', 'score')
                ->withCount('publishedRatingsReceived')
                ->withExchangesCount()
                // Last, so withAvg/withCount have already selected users.*
                ->when($viewer, fn ($o) => $o->addSelect(['blocked_by_me' => Block::query()
                    ->selectRaw('count(*) > 0')
                    ->where('user_blocker_id', $viewer->id)
                    ->whereColumn('user_blocked_id', 'users.id'),
                ]))
                // And the other way round, for BookPolicy/UserPolicy (the offers show books the viewer may no longer see)
                ->when($viewer, fn ($o) => $o->withBlockedMe($viewer)),
        ]);
    }

    /** @return BelongsTo<User, $this> */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /** @return BelongsTo<Language, $this> */
    public function language(): BelongsTo
    {
        return $this->belongsTo(Language::class);
    }

    /** @return BelongsTo<BindingType, $this> */
    public function bindingType(): BelongsTo
    {
        return $this->belongsTo(BindingType::class);
    }

    /** @return BelongsTo<BookCondition, $this> */
    public function condition(): BelongsTo
    {
        return $this->belongsTo(BookCondition::class, 'condition_id');
    }

    /** @return BelongsToMany<Category, $this> */
    public function categories(): BelongsToMany
    {
        return $this->belongsToMany(Category::class);
    }

    /** @return BelongsToMany<Defect, $this> */
    public function defects(): BelongsToMany
    {
        return $this->belongsToMany(Defect::class);
    }

    /** @return HasMany<BookPhoto, $this> */
    public function photos(): HasMany
    {
        return $this->hasMany(BookPhoto::class)->orderBy('position');
    }
}
