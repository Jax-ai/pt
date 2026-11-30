<?php

namespace App\Livewire;

use App\Models\MuscleMap;
use App\Services\PhysiqueService;
use Illuminate\View\View;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * 3D muscle map: the athlete's muscle development on an anatomical body, compared with a physique tier.
 * The page is drawn client-side (resources/js/physique); these actions persist changes.
 */
#[Title('Muscle map')]
class Physique extends Component
{
    #[Renderless]
    public function setTarget(string $tier, PhysiqueService $physique): void
    {
        $physique->setTarget($tier);
    }

    /**
     * Save the athlete's own rating (sliders) as a new snapshot.
     *
     * @param  array<string, float|int|string>  $levels
     * @return array<string, mixed> the refreshed page data
     */
    #[Renderless]
    public function saveRatings(array $levels, PhysiqueService $physique): array
    {
        $physique->save($levels, ['source' => 'manual']);
        $this->dispatch('toast', message: 'Muscle map saved');

        return $physique->payload();
    }

    /**
     * A previous snapshot, to view on the body.
     *
     * @return array<string, mixed>
     */
    #[Renderless]
    public function snapshot(int $id, PhysiqueService $physique): array
    {
        return $physique->present(MuscleMap::findOrFail($id));
    }

    public function render(PhysiqueService $physique): View
    {
        return view('livewire.physique', ['payload' => $physique->payload()]);
    }
}
