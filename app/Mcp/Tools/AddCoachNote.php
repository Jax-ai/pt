<?php

namespace App\Mcp\Tools;

use App\Models\CoachNote;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\Server\Attributes\Description;

#[Description('Post a coach note to the athlete\'s dashboard (weekly review, explanation of a change, form advice, motivation). Plain text; blank lines separate paragraphs.')]
class AddCoachNote extends BaseTool
{
    protected string $name = 'add_coach_note';

    public function schema(JsonSchema $schema): array
    {
        return [
            'title' => $schema->string()->required(),
            'body' => $schema->string()->required(),
            'type' => $schema->string()->enum(['note', 'weekly_review', 'program_change', 'analysis', 'feedback']),
            'pinned' => $schema->boolean()->description('Pin to the top (unpins others)'),
        ];
    }

    protected function run(Request $request): Response
    {
        if ($request->get('pinned')) {
            CoachNote::where('pinned', true)->update(['pinned' => false]);
        }
        $n = CoachNote::create(['date' => $this->program()->today(), 'author' => 'claude', 'type' => $request->get('type') ?? 'note',
            'title' => $request->get('title'), 'body' => $request->get('body'), 'pinned' => (bool) $request->get('pinned')]);

        return $this->json(['saved' => true, 'id' => $n->id]);
    }
}
