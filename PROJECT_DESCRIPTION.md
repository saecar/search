# Web PKL API - Project Description for CV

## Overview
Web PKL API is a Laravel 13-based application with Inertia.js v3 React frontend, designed to manage PKL (Praktek Kerja Lapangan) processes with modern full-stack architecture.

## Technology Stack
- **Framework:** Laravel 13 (PHP 8.3)
- **Frontend:** Inertia.js v3 + React
- **Database:** PostgreSQL
- **Auth:** Laravel Sanctum API tokens + Google OAuth
- **AI:** Google Gemini API integration
- **Other:** Laravel Wayfinder, Google API Client, Laravel Excel

## Key Features
- Multi-user authentication with role-based access control
- Automated outreach email system with whitelist and daily limits
- Gmail API integration for email sending
- AI-powered automation using Google Gemini models
- Structured CORS configuration for development
- Database seeding and factories for testing
- Well-organized API endpoints

## CV Highlights
- Laravel ecosystem mastery (13.x, Sanctum, Wayfinder, Tinker)
- Inertia.js + React SPA development without complex build setup
- RESTful API design and development
- Third-party API integration (Google Services, Gemini AI)
- PostgreSQL database design and relationships
- Automation and workflow management
- Testing methodology with Pest PHP

## Running Instructions
1. `composer install`
2. `.env` copy dari `.env.example`, generate key, migrate database
3. `npm install && npm run build`
4. `php artisan serve`

**Note:** Sesuaikan DB credentials di `.env` dan Google OAuth credentials sesuai kebutuhan development/production environment.