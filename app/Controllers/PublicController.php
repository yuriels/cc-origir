<?php
declare(strict_types=1);

namespace Origir\CC\Controllers;

use Origir\CC\SyncService;

final class PublicController
{
    public function home(): void
    {
        $siteName = (string) setting('site_name', CC_NAME);
        $projects = SyncService::projectsWithLatest(true);
        $stats = SyncService::projectStats();
        render('public/home', [
            'pageTitle' => $siteName . ' · GitHub Releases 同步与镜像',
            'metaDescription' => (string) setting('site_description', 'GitHub Releases 同步、版本检测接口与下载镜像服务。'),
            'activeNav' => 'home',
            'projects' => $projects,
            'stats' => $stats,
            'siteUrl' => base_url(),
        ], 'layouts/public');
    }

    public function project(string $slug): void
    {
        $project = SyncService::findEnabledProjectBySlug($slug);
        if ($project === null) {
            $this->notFound();
            return;
        }
        $releases = SyncService::releasesFor((int) $project['id'], 30, true);
        foreach ($releases as &$release) {
            $release['assets'] = SyncService::assetsForRelease((int) $release['id'], true);
        }
        unset($release);
        $latest = SyncService::latestRelease($project);
        render('public/project', [
            'pageTitle' => $project['name'] . ' · ' . setting('site_name', CC_NAME),
            'metaDescription' => (string) $project['description'],
            'activeNav' => 'projects',
            'project' => $project,
            'releases' => $releases,
            'latestTag' => $latest['tag'] ?? null,
            'apiLatest' => api_url('/api/v1/projects/' . rawurlencode((string) $project['slug']) . '/latest'),
            'apiReleases' => api_url('/api/v1/projects/' . rawurlencode((string) $project['slug']) . '/releases'),
            'githubMirror' => api_url('/repos/' . $project['repo_owner'] . '/' . $project['repo_name'] . '/releases/latest'),
        ], 'layouts/public');
    }

    public function station(): void
    {
        if (!setting_on('station_enabled', true)) {
            $this->notFound();
            return;
        }
        $projects = SyncService::projectsWithLatest(true);
        $items = [];
        $allCategories = [];
        foreach ($projects as $project) {
            $latest = $project['latest'] ?? null;
            $assets = is_array($latest) ? SyncService::assetsForRelease((int) $latest['id'], true) : [];
            $categories = SyncService::categoriesFor((int) $project['id']);
            foreach ($categories as $category) {
                $allCategories[(string) $category['slug']] = (string) $category['name'];
            }
            $items[] = [
                'project' => $project,
                'latest' => $latest,
                'assets' => $assets,
                'categories' => $categories,
            ];
        }
        render('public/station', [
            'pageTitle' => '更新站 · ' . setting('site_name', CC_NAME),
            'metaDescription' => '按项目与安装包分类查看并下载最新版本，提供 .sha256 校验文件。',
            'activeNav' => 'station',
            'items' => $items,
            'allCategories' => $allCategories,
        ], 'layouts/public');
    }

    public function docs(): void
    {
        $projects = SyncService::projectsWithLatest(true);
        $example = (string) ($projects[0]['slug'] ?? 'pixora');
        render('public/docs', [
            'pageTitle' => 'API 文档 · ' . setting('site_name', CC_NAME),
            'metaDescription' => 'ORIGIR · CC 更新检测、下载镜像与 GitHub 兼容接口文档。',
            'activeNav' => 'docs',
            'baseUrl' => base_url(),
            'exampleSlug' => $example,
        ], 'layouts/public');
    }

    public function notFound(): void
    {
        http_response_code(404);
        render('public/404', [
            'pageTitle' => '页面不存在 · ' . setting('site_name', CC_NAME),
            'activeNav' => '',
        ], 'layouts/public');
    }
}
