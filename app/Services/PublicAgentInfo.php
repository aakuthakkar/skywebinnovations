<?php

namespace App\Services;

use App\Models\Service;
use App\Models\Project;
use App\Models\Setting;

class PublicAgentInfo
{
    public const SITE = 'https://skywebinnovations.com';
    public const NAME = 'com.skywebinnovations/company';
    public const TITLE = 'Sky Web Innovations';
    public const VERSION = '1.0.0';
    public const DESCRIPTION = 'Read-only public company, services, portfolio and quotation information.';
    public const PROTOCOLS = ['2025-11-25', '2025-06-18', '2025-03-26'];

    public static function tools(): array
    {
        $descriptions = [
            'get_company_information' => 'Find out about Sky Web Innovations, its founder and public contact links.',
            'list_services' => 'List currently published development and technical support services.',
            'list_portfolio' => 'List published project showcase entries.',
            'get_quote_options' => 'Find the cost calculator and contact page to request a tailored quotation. Does not submit a request.',
        ];

        $tools = [];
        foreach ($descriptions as $name => $description) {
            $tools[] = [
                'name' => $name,
                'description' => $description,
                'inputSchema' => ['type' => 'object', 'properties' => new \stdClass(), 'additionalProperties' => false],
                'annotations' => ['readOnlyHint' => true, 'destructiveHint' => false, 'idempotentHint' => true, 'openWorldHint' => false],
            ];
        }

        return $tools;
    }

    public function call(string $name): array
    {
        return match ($name) {
            'get_company_information' => [
                'name' => self::TITLE,
                'description' => 'Websites, custom web applications and SaaS products for businesses worldwide.',
                'founder' => Setting::get('founder_name', 'Aakash Thakkar'),
                'website' => self::SITE,
                'about' => self::SITE.'/about',
                'email' => Setting::get('contact_email', 'info@skywebinnovations.com'),
                'contact' => self::SITE.'/contact',
            ],
            'list_services' => [
                'services' => Service::ordered()->limit(100)->get(['name', 'description'])->map(fn ($service) => [
                    'name' => $service->name,
                    'description' => strip_tags($service->description ?? ''),
                ])->all(),
                'url' => self::SITE.'/#services',
            ],
            'list_portfolio' => [
                'projects' => Project::published()->limit(50)->get(['title', 'description', 'category'])->map(fn ($project) => [
                    'title' => $project->title,
                    'description' => strip_tags($project->description ?? ''),
                    'category' => $project->category,
                ])->all(),
                'url' => self::SITE.'/#work',
            ],
            'get_quote_options' => [
                'calculator' => self::SITE.'/website-cost-calculator',
                'contact' => self::SITE.'/contact',
                'note' => 'Estimates are indicative. Final scope, timeline and pricing require a written quotation. No inquiry has been submitted.',
            ],
            default => throw new \InvalidArgumentException('Unknown tool'),
        };
    }
}
