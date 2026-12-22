<?php

namespace App\Modules\Orders\Http;

use App\Http\Controllers\Controller;
use App\Models\CompanySettings;
use App\Modules\Orders\Jobs\AnalyzeOrderMessage;
use App\Modules\Orders\Jobs\GenerateOrderSurvey;
use App\Modules\Orders\Models\LegalOrder;
use App\Modules\Orders\Models\OrderAiSetting;
use App\Modules\Orders\Models\OrderEvent;
use App\Modules\Orders\Models\OrderSurvey;
use App\Modules\Orders\Models\OrderTask;
use App\Modules\Orders\Services\OrderAccess;
use App\Modules\Orders\Services\OrderSurveyGenerator;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class OrderSurveyController extends Controller
{
    private function check(Request $r, LegalOrder $order, OrderTask $task, ?OrderSurvey $survey = null, bool $write = true): void
    {
        $access = app(OrderAccess::class);
        $access->authorize($r->user(), $order);
        abort_unless($task->legal_order_id === $order->id, 404);
        if ($survey) {
            abort_unless($survey->legal_order_id === $order->id && $survey->legal_order_task_id === $task->id, 404);
        }
        if ($write) {
            abort_unless($access->manage($r->user(), $order), 403);
            abort_if(in_array($order->status, ['completed', 'cancelled'], true) || in_array($task->status, ['completed', 'cancelled'], true), 422, 'Zadanie lub zlecenie jest zamknięte.');
        }
    }

    public function create(Request $r, LegalOrder $order, OrderTask $task)
    {
        $this->check($r, $order, $task);

        return view('orders.surveys.create', compact('order', 'task'));
    }

    public function store(Request $r, LegalOrder $order, OrderTask $task)
    {
        $this->check($r, $order, $task);
        $data = $r->validate(['instructions' => 'required|string|min:5|max:20000', 'mode' => 'required|in:ai,manual']);
        $ai = OrderAiSetting::configured();
        if ($data['mode'] === 'ai' && (! $ai->enabled || ! $ai->ready())) {
            throw ValidationException::withMessages(['instructions' => 'AI wymaga włączenia w ustawieniach poczty. Możesz utworzyć pytania ręcznie.']);
        }
        $questions = null;
        if ($data['mode'] === 'manual') {
            $questions = OrderSurveyGenerator::questions(array_map(fn ($label) => ['label' => $label, 'type' => 'long', 'required' => true], preg_split('/\R/u', $data['instructions'])));
        }
        $survey = DB::transaction(function () use ($r, $order, $task, $data, $questions) {
            $survey = OrderSurvey::create(['legal_order_id' => $order->id, 'legal_order_task_id' => $task->id, 'created_by' => $r->user()->id,
                'title' => 'Ankieta do zadania', 'instructions' => $data['instructions'], 'questions' => $questions,
                'status' => $data['mode'] === 'ai' ? 'queued' : 'draft']);
            OrderEvent::record($order, 'survey_created', 'Utworzono szkic ankiety przy zadaniu „'.$task->title.'”.', $r->user()->id);
            if ($data['mode'] === 'ai') {
                GenerateOrderSurvey::dispatch($survey->id)->afterCommit();
            }

            return $survey;
        });

        return redirect()->route('orders.surveys.edit', [$order, $task, $survey]);
    }

    public function edit(Request $r, LegalOrder $order, OrderTask $task, OrderSurvey $survey)
    {
        $this->check($r, $order, $task, $survey, false);

        return view('orders.surveys.edit', ['order' => $order, 'task' => $task, 'survey' => $survey, 'types' => OrderSurveyGenerator::TYPES,
            'canEdit' => app(OrderAccess::class)->manage($r->user(), $order) && ! in_array($order->status, ['completed', 'cancelled'], true) && ! in_array($task->status, ['completed', 'cancelled'], true)]);
    }

    public function status(Request $r, LegalOrder $order, OrderTask $task, OrderSurvey $survey)
    {
        $this->check($r, $order, $task, $survey, false);

        return response()->json(['status' => $survey->status])->header('Cache-Control', 'private, no-store');
    }

    public function update(Request $r, LegalOrder $order, OrderTask $task, OrderSurvey $survey)
    {
        $this->check($r, $order, $task, $survey);
        $data = $r->validate(['title' => 'required|string|max:255', 'intro' => 'nullable|string|max:3000', 'questions' => 'required|array|max:20', 'intent' => 'nullable|in:save,publish']);
        $data['questions'] = OrderSurveyGenerator::questions($data['questions']);
        $publish = ($data['intent'] ?? 'save') === 'publish';
        unset($data['intent']);
        if ($publish) {
            $r->validate(['days' => 'required|integer|min:1|max:90', 'confirm_publish' => 'required|accepted']);
        }
        DB::transaction(function () use ($r, $survey, $data, $publish, $order) {
            $lockedOrder = LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            abort_if(in_array($lockedOrder->status, ['completed', 'cancelled'], true), 422);
            $current = OrderSurvey::whereKey($survey->id)->lockForUpdate()->firstOrFail();
            abort_unless(in_array($current->status, ['draft', 'failed'], true), 422, 'Udostępnionej ankiety nie można zmieniać. Utwórz nową ankietę.');
            $current->update($data + ['status' => 'draft']);
            if ($publish) {
                $token = Str::random(64);
                $current->update(['status' => 'published', 'public_token' => $token, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDays((int) $r->days)]);
                OrderEvent::record($order, 'survey_published', 'Udostępniono ankietę „'.$current->title.'”.', $r->user()->id);
            }
        });

        return back()->with('success', $publish ? 'Link jest gotowy. Skopiuj go i wyślij wybranemu odbiorcy.' : 'Zapisano pytania. Sprawdź je i utwórz link dla odbiorcy.');
    }

    public function revoke(Request $r, LegalOrder $order, OrderTask $task, OrderSurvey $survey)
    {
        $this->check($r, $order, $task, $survey);
        $r->validate(['confirm_revoke' => 'required|accepted']);
        DB::transaction(function () use ($r, $survey, $order) {
            LegalOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $current = OrderSurvey::whereKey($survey->id)->lockForUpdate()->firstOrFail();
            $current->update(['status' => 'revoked', 'public_token' => null, 'token_hash' => null]);
            OrderEvent::record($order, 'survey_revoked', 'Wyłączono link do ankiety „'.$current->title.'”. Odpowiedzi zachowano.', $r->user()->id);
        });

        return back()->with('success', 'Link został wyłączony.');
    }

    private function byToken(string $token): OrderSurvey
    {
        abort_unless(CompanySettings::moduleIsEnabled('orders'), 410, 'Link jest nieaktywny lub wygasł.');
        $survey = OrderSurvey::where('token_hash', hash('sha256', $token))->first();
        abort_unless($survey && in_array($survey->status, ['published', 'completed'], true) && $survey->expires_at?->isFuture()
            && $survey->task && $survey->task->legal_order_id === $survey->legal_order_id && ! in_array($survey->task->status, ['completed', 'cancelled'], true)
            && $survey->order && ! in_array($survey->order->status, ['completed', 'cancelled'], true), 410, 'Link jest nieaktywny lub wygasł.');

        return $survey;
    }

    public function publicShow(string $token)
    {
        $survey = $this->byToken($token);

        return response()->view('orders.surveys.public', ['survey' => $survey, 'token' => $token, 'brand' => CompanySettings::first()?->name ?? config('app.name')])
            ->header('Cache-Control', 'private, no-store');
    }

    public function submit(Request $r, string $token)
    {
        $survey = $this->byToken($token);
        DB::transaction(function () use ($r, $survey) {
            $lockedOrder = LegalOrder::whereKey($survey->legal_order_id)->lockForUpdate()->firstOrFail();
            $current = OrderSurvey::whereKey($survey->id)->lockForUpdate()->firstOrFail();
            if ($current->submitted_at) {
                return;
            }
            abort_unless(! in_array($lockedOrder->status, ['completed', 'cancelled'], true) && $current->available(), 410);
            $questions = $current->questions;
            $rules = ['respondent_name' => 'required|string|max:255', 'answers' => ['present', 'array:'.implode(',', array_column($questions, 'id'))]];
            $labels = [];
            foreach ($questions as $q) {
                $field = 'answers.'.$q['id'];
                $labels[$field] = $q['label'];
                $rules[$field] = [$q['required'] ? 'required' : 'nullable'];
                $rules[$field] = array_merge($rules[$field], match ($q['type']) {
                    'date' => ['date_format:Y-m-d'], 'number' => ['numeric', 'between:-1000000000,1000000000'],
                    'choice' => ['string', Rule::in($q['options'])], 'short' => ['string', 'max:500'], default => ['string', 'max:10000'],
                });
            }
            $data = $r->validate($rules, [], $labels);
            $current->update(['status' => 'completed', 'respondent_name' => $data['respondent_name'], 'answers' => $data['answers'], 'submitted_at' => now()]);
            $body = 'Odpowiedzi z ankiety: '.$current->title."\nOsoba wskazana przez wypełniającego: ".$data['respondent_name']."\nTożsamość nie była potwierdzana logowaniem.\n\n";
            foreach ($questions as $q) {
                $body .= $q['label']."\n".($data['answers'][$q['id']] ?? 'Nie podano')."\n\n";
            }
            $ai = OrderAiSetting::configured();
            $message = $current->order->messages()->create(['source_key' => 'survey:'.$current->id, 'sender' => mb_substr('Ankieta — '.$data['respondent_name'], 0, 255),
                'recipient' => 'Zespół zlecenia', 'subject' => 'Odpowiedzi: '.mb_substr($current->title, 0, 240), 'body' => $body, 'received_at' => now(),
                'direction' => 'incoming', 'status' => 'received', 'analysis_status' => $ai->enabled && $ai->ready() ? 'pending' : 'manual']);
            OrderEvent::record($current->order, 'survey_response', 'Otrzymano odpowiedzi na ankietę „'.$current->title.'”. Osoba wskazana: '.$data['respondent_name'].'.');
            if ($ai->enabled && $ai->ready()) {
                AnalyzeOrderMessage::dispatch($message->id)->afterCommit();
            }
        });

        return redirect()->route('orders.survey.public', ['token' => $token], 303);
    }
}
