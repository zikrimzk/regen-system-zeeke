<?php
declare(strict_types=1);

namespace ReGen;

/** Agent field and tool contracts for existing workspace operations. */
final class MochiCapabilities
{
    public const FIELDS = [
        'summary'=>['summary'],
        'experience'=>['jobTitle','company','employmentType','locationCountry','location','startDate','endDate','bullets'],
        'education'=>['degree','institution','institutionCountry','location','cgpa','startDate','endDate'],
        'projects'=>['title','type','bullets'],
        'extracurricular'=>['organization','role','bullets'],
        'skills'=>['technical','software','interpersonal','language'],
        'achievements'=>['items'],
        'certifications'=>['items'],
        'additional'=>['kind','title','items'],
        'references'=>['name','position'],
        'letter'=>['company','role','job_description','company_details','body'],
    ];

    private const SUPPORT_ROUTE = '/support';
    private const PRODUCT_HELP = [
        'overview'=>'K-Progress shows the active resume, section coverage, saved letters and writing review.',
        'studio'=>'Resume Studio edits sections and document settings. Save and open Preview before exporting. If an access prompt appears, check the package or Coin terms before continuing.',
        'letters'=>'Cover Letter Studio has Saved letters, employer, role, job description, body and PDF preview.',
        'billing'=>'K-Store shows packages, Coin activity and payment history. Use the payment reference in an issue report and omit card details.',
        'support'=>'Support accepts user-reviewed requests. Include the action taken, expected and actual behavior, and an error message if available. Omit passwords, OTPs and payment details.',
        'profile'=>'Profile & security contains account settings, privacy and device sessions.',
    ];

    private ?array $ticket = null;
    private ?string $navigation = null;

    public function __construct(
        private readonly array $features = [],
        private readonly array $passages = [],
        private readonly array $records = [],
        private readonly array $destinations = [],
    ) {}

    public function tools(): array
    {
        $tools = [
            self::definition('get_product_help','Get current Kerjayaku page guidance. Does not inspect orders, logs or account records.',
                ['page'=>['type'=>'string','enum'=>array_keys(self::PRODUCT_HELP)]]),
        ];
        if ($this->passages) {
            $tools[] = self::definition('read_saved_passage','Read a candidate-authorized saved writing passage using a provided identifier.',
                ['id'=>['type'=>'string','enum'=>array_keys($this->passages)]]);
        }
        if ($this->records) {
            $tools[] = self::definition('read_saved_record','Read the fields of one authorized resume record using an offered identifier.',
                ['id'=>['type'=>'string','enum'=>array_keys($this->records)]]);
        }
        if ($this->features['support']['available'] ?? false) {
            $tools[] = self::definition('prepare_support_ticket','Prepare a reviewable support form draft when the candidate asks to report an issue. This does not submit it.',
                ['category'=>['type'=>'string','enum'=>SupportRepository::CATEGORIES],'subject'=>['type'=>'string'],'body'=>['type'=>'string']]);
        }
        if ($this->destinations) {
            $tools[] = self::definition('navigate_workspace','Select an authorized Studio section when moving helps the candidate act on an explicit request.',
                ['section'=>['type'=>'string','enum'=>$this->destinations]]);
        }
        return $tools;
    }

    private static function definition(string $name, string $description, array $properties): array
    {
        return ['type'=>'function','name'=>$name,'description'=>$description,'strict'=>true,'parameters'=>[
            'type'=>'object','properties'=>$properties,'required'=>array_keys($properties),'additionalProperties'=>false,
        ]];
    }

    public function execute(string $name, array $args): array
    {
        return match ($name) {
            'get_product_help' => $this->productHelp($args),
            'read_saved_passage' => $this->passage($args),
            'read_saved_record' => $this->record($args),
            'prepare_support_ticket' => $this->ticket($args),
            'navigate_workspace' => $this->navigate($args),
            default => ['ok'=>false,'reason'=>'unknown_tool'],
        };
    }

    public function supportDraft(): ?array
    {
        return $this->ticket;
    }

    public function destination(): ?string
    {
        return $this->navigation;
    }

    private function navigate(array $args): array
    {
        $section = $args['section'] ?? null;
        if (count($args) !== 1 || !is_string($section) || !in_array($section, $this->destinations, true)) {
            return ['ok'=>false,'reason'=>'destination_unavailable'];
        }
        if ($this->navigation !== null) return ['ok'=>false,'reason'=>'destination_already_selected'];
        $this->navigation = $section;
        return ['ok'=>true,'section'=>$section,'status'=>'navigation_ready','unsaved_edits_guarded'=>true];
    }

    private function productHelp(array $args): array
    {
        $page = $args['page'] ?? null;
        if (count($args) !== 1 || !is_string($page) || !isset(self::PRODUCT_HELP[$page])) return ['ok'=>false,'reason'=>'invalid_page'];
        $href = Navigation::WORKSPACE[$page][0];
        foreach (FeaturePolicy::forRoute($href, 'GET') as $feature) {
            if (isset($this->features[$feature]) && !$this->features[$feature]['available']) {
                return ['ok'=>false,'reason'=>'feature_unavailable'];
            }
        }
        return ['ok'=>true,'page'=>$page,'href'=>$href,'guidance'=>self::PRODUCT_HELP[$page]];
    }

    private function passage(array $args): array
    {
        $id = $args['id'] ?? null;
        $passage = count($args) === 1 && is_string($id) ? ($this->passages[$id] ?? null) : null;
        return $passage ? ['ok'=>true,'passage'=>array_diff_key($passage, ['path'=>true])]
            : ['ok'=>false,'reason'=>'passage_unavailable'];
    }

    private function record(array $args): array
    {
        $id = $args['id'] ?? null;
        $record = count($args) === 1 && is_string($id) ? ($this->records[$id] ?? null) : null;
        return $record ? ['ok'=>true,'section'=>$record['section'],'label'=>$record['label'],'fields'=>$record['fields']]
            : ['ok'=>false,'reason'=>'record_unavailable'];
    }

    private function ticket(array $args): array
    {
        if (!($this->features['support']['available'] ?? false)) return ['ok'=>false,'reason'=>'feature_unavailable'];
        if ($this->ticket !== null) return ['ok'=>false,'reason'=>'draft_already_prepared'];
        $category = $args['category'] ?? null;
        $subject = self::supportText($args['subject'] ?? null, 180, false);
        $body = self::supportText($args['body'] ?? null, 4000, true);
        if (count($args) !== 3 || !is_string($category) || !in_array($category, SupportRepository::CATEGORIES, true)
            || mb_strlen($subject) < 5 || mb_strlen($body) < 10) {
            return ['ok'=>false,'reason'=>'invalid_ticket_draft'];
        }
        $this->ticket = ['category'=>$category,'subject'=>$subject,'body'=>$body,'href'=>self::SUPPORT_ROUTE.'?new=1&topic='.$category];
        return ['ok'=>true,'status'=>'draft_ready','requires_user_submission'=>true];
    }

    private static function supportText(mixed $value, int $limit, bool $multiline): string
    {
        if (!is_string($value) || !mb_check_encoding($value, 'UTF-8') || mb_strlen($value) > $limit) return '';
        if (preg_match('/\b(?:sk-(?:proj-)?[A-Za-z0-9_-]{16,}|(?:password|otp|passcode|kata laluan)\s*[:=])/iu', $value)) return '';
        return MochiCoach::redact(Sanitizer::cleanText($value, $multiline, $limit));
    }
}
