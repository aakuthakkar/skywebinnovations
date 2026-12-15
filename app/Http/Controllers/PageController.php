<?php

namespace App\Http\Controllers;

use App\Models\FaqItem;
use App\Models\Page;
use App\Models\Service;
use App\Models\Setting;
use App\Models\TechStackItem;
use App\Models\WhyUsItem;
use App\Models\EngagementModel;
use App\Models\ProcessStep;
use App\Models\Project;
use Illuminate\Http\Request;

class PageController extends Controller
{
    use HasSeoSettings;

    public function contact()
    {
        $settings = $this->seoSettings([
            'meta_title' => 'Contact Sky Web Innovations | Project Inquiries',
            'meta_description' => 'Contact Sky Web Innovations to discuss website development, custom software and SaaS projects.',
        ]);

        return view('contact', compact('settings'));
    }

    public function show($slug)
    {
        $page = Page::where('slug', $slug)->published()->first();

        // The public About page is useful even when an existing installation has no
        // CMS record yet. A published CMS page always takes precedence.
        if (!$page && $slug === 'about') {
            $page = new Page([
                'title' => 'About Us',
                'slug' => 'about',
                'excerpt' => 'Sky Web Innovations builds websites, custom web applications and SaaS products.',
                'content' => '<p>Sky Web Innovations is a web development and digital product company helping businesses, startups and agencies build reliable, scalable digital solutions.</p><p>Led by Aakash Thakkar, our team combines strategy, design, development and technical expertise to support projects from initial planning to launch and ongoing maintenance.</p><p><a href="/#services">Explore our services</a> or <a href="/contact">discuss your project</a>.</p>',
            ]);
        }
        abort_unless($page, 404);

        $settings = $this->seoSettings(array_merge([
            'meta_title' => $page->meta_title ?: ($page->title . ' | Sky Web Innovations'),
            'meta_description' => $page->meta_description ?: ($page->excerpt ?: Setting::get('meta_description', '')),
            'meta_image' => $page->og_image ?: Setting::get('meta_image', '/assets/og-image.jpg'),
        ], $page->meta_keywords ? ['meta_keywords' => $page->meta_keywords] : []));

        $services = Service::ordered()->get();
        $projects = Project::published()->get();
        $whyUsItems = WhyUsItem::ordered()->get();
        $processSteps = ProcessStep::ordered()->get();
        $engagementModels = EngagementModel::published()->get();
        $faqItems = FaqItem::published()->get();
        $techStackItems = TechStackItem::published()->get();

        return view('page', compact(
            'page', 'settings', 'services', 'projects',
            'whyUsItems', 'processSteps', 'engagementModels',
            'faqItems', 'techStackItems'
        ))->with([
            'showFounder' => true,
            'showWhyUs' => true,
            'showServices' => true,
            'showWork' => true,
            'showEngage' => true,
            'showFaq' => true,
        ]);
    }
}
