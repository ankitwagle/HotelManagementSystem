# LUXESTAY HOTEL MANAGEMENT SYSTEM

# =================================

# 

# A PHP/MySQL web-based hotel management and room reservation system.

# 

# PROJECT OVERVIEW

# \----------------

# LuxeStay provides a complete hotel-management workflow for guests, administrators,

# and CEO users. The system includes room browsing, reservations, authentication,

# payments, notifications, reporting, refund handling, OTP-related flows, and

# administrative/CEO dashboards.

# 

# TECHNOLOGY STACK

# \----------------

# \- PHP 8.x

# \- MySQL / MariaDB

# \- HTML5

# \- CSS3

# \- JavaScript

# \- PDO for database access

# \- Composer

# \- PHPMailer for email

# \- Stripe PHP SDK for payment integration

# \- PHP sessions and CSRF protection

# 

# MAIN FEATURES

# \-------------

# Customer / Guest:

# \- Hotel homepage

# \- Browse room types and room details

# \- Room availability and reservation flow

# \- User registration and login

# \- Remember-me login option

# \- Forgot/reset password flow

# \- OTP verification flows

# \- View reservations

# \- Payment-related features

# \- Notifications

# \- Reviews / feedback

# \- Google Maps location link

# 

# Administrator:

# \- Dashboard

# \- Reservation management

# \- Guest/customer management

# \- Room management

# \- Payment management

# \- Feedback/review management

# \- Notifications

# \- Reports and analytics

# \- Administrative account management

# 

# CEO:

# \- CEO-level access and dashboard pages

# \- Management/reporting views according to the configured role permissions

# 

# PROJECT STRUCTURE

# \-----------------

# HotelManagementSystem/

# |

# +-- assets/                  Static application assets

# +-- config/                  Application, database, mail and Stripe configuration

# +-- controllers/             Authentication, reservation, payment, refund, OTP, etc.

# +-- database/                MySQL database dump

# +-- models/                  Database/application models

# +-- public/

# |   +-- css/                 Customer, authentication, admin and CEO styles

# |   +-- images/              Public images

# |   +-- uploads/             Uploaded room/media files

# +-- services/                Supporting services such as email

# +-- views/

# |   +-- admin/               Administrator pages

# |   +-- auth/                Authentication pages

# |   +-- customer/            Customer pages

# |   +-- ceo/                 CEO pages

# +-- index.php                Main homepage

# +-- login.php                Login controller/page

# +-- register.php             Registration controller/page

# +-- logout.php               Logout

# +-- reservation.php          Reservation entry point

# +-- stripe-webhook.php       Stripe webhook endpoint

# +-- composer.json            PHP dependencies

# +-- database/hotel\_management.sql

# +-- .gitignore               Git ignore rules

# 

# REQUIREMENTS

# \------------

# Install the following before running the project:

# 

# 1\. PHP 8.x with:

# &#x20;  - PDO

# &#x20;  - PDO MySQL

# &#x20;  - OpenSSL

# &#x20;  - cURL

# &#x20;  - JSON

# &#x20;  - mbstring

# 

# 2\. MySQL or MariaDB

# 

# 3\. Composer

# 

# 4\. A browser such as Chrome, Edge, Firefox, or Brave

# 

# DATABASE SETUP

# \-------------

# 1\. Start MySQL.

# 2\. Create a database named:

# 

# &#x20;  hotel\_management\_new

# 

# 3\. Import:

# 

# &#x20;  database/hotel\_management.sql

# 

# &#x20;  into that database.

# 

# Example using MySQL:

# 

# &#x20;  mysql -u root -p hotel\_management\_new < database/hotel\_management.sql

# 

# If your local MySQL username/password/database name is different, update

# config/database.php accordingly.

# 

# CURRENT DATABASE CONFIGURATION

# \-------------------------------

# The current project is configured in config/database.php with:

# 

# &#x20;  Host:     localhost

# &#x20;  Database: hotel\_management\_new

# &#x20;  Username: root

# &#x20;  Password: empty

# 

# Change these values only if your local MySQL setup is different.

# 

# INSTALL PHP DEPENDENCIES

# \------------------------

# From the project root:

# 

# &#x20;  composer install

# 

# The project uses packages including:

# \- phpmailer/phpmailer

# \- stripe/stripe-php

# \- vlucas/phpdotenv

# 

# ENVIRONMENT VARIABLES

# \---------------------

# Do NOT upload your real .env file to GitHub.

# 

# Create a local .env file in the project root containing the credentials

# required by your local environment.

# 

# Typical variables include:

# 

# &#x20;  MAIL\_HOST=

# &#x20;  MAIL\_PORT=

# &#x20;  MAIL\_USERNAME=

# &#x20;  MAIL\_PASSWORD=

# &#x20;  MAIL\_FROM\_ADDRESS=

# &#x20;  MAIL\_FROM\_NAME=

# 

# &#x20;  STRIPE\_SECRET\_KEY=

# &#x20;  STRIPE\_PUBLISHABLE\_KEY=

# &#x20;  STRIPE\_WEBHOOK\_SECRET=

# 

# The .gitignore file is configured to ignore .env files.

# 

# RUN THE PROJECT LOCALLY

# \-----------------------

# Open a terminal in the project root:

# 

# &#x20;  cd HotelManagementSystem

# 

# Then start PHP's development server:

# 

# &#x20;  php -S localhost:8000

# 

# Open:

# 

# &#x20;  http://localhost:8000/index.php

# 

# Login page:

# 

# &#x20;  http://localhost:8000/login.php

# 

# IMPORTANT:

# The application currently uses BASE\_URL:

# 

# &#x20;  http://localhost:8000

# 

# If you run the project on another port or host, update the application

# configuration where required.

# 

# AUTHENTICATION AND ROLES

# \------------------------

# The system uses PHP sessions for authentication.

# 

# Configured roles include:

# 

# \- guest

# \- admin

# \- ceo

# 

# Access to admin and CEO pages is controlled by the application's authentication

# and authorization helpers.

# 

# PAYMENTS

# \--------

# Stripe integration is included in the project.

# 

# Before testing real payment functionality:

# 1\. Configure the Stripe keys in .env.

# 2\. Configure the Stripe webhook secret.

# 3\. Use Stripe test/sandbox credentials while developing.

# 4\. Never commit secret API keys to GitHub.

# 

# EMAIL

# \-----

# PHPMailer is used for email-related functionality.

# 

# Configure the mail credentials in .env before testing email-dependent features.

# 

# SECURITY NOTES

# \--------------

# \- Never commit .env or API secrets.

# \- Never publish database passwords or Stripe secret keys.

# \- Use test Stripe keys during development.

# \- Use HTTPS in production.

# \- Change default/local database credentials before deployment.

# \- Keep PHP, Composer packages, and server software updated.

# 

# GITHUB

# \------

# The project should be committed to GitHub without private credentials.

# 

# Before pushing, verify:

# 

# &#x20;  git status

# 

# Make sure .env is NOT listed as a file to commit.

# 

# If the project already has a Git repository:

# 

# &#x20;  git remote -v

# 

# Then:

# 

# &#x20;  git add .

# &#x20;  git status

# &#x20;  git commit -m "Update LuxeStay hotel management system"

# &#x20;  git push origin main

# 

# If you are creating a NEW GitHub repository:

# 

# 1\. Create an empty repository on GitHub.

# 2\. From the project folder run:

# 

# &#x20;  git init

# &#x20;  git branch -M main

# &#x20;  git remote add origin https://github.com/YOUR-USERNAME/YOUR-REPOSITORY.git

# &#x20;  git add .

# &#x20;  git commit -m "Initial commit - LuxeStay Hotel Management System"

# &#x20;  git push -u origin main

# 

# IMPORTANT GITHUB WARNING

# \------------------------

# The project contains a .env file locally. It contains private configuration

# values and MUST NOT be uploaded to GitHub.

# 

# The .gitignore already contains:

# 

# &#x20;  .env

# &#x20;  .env.\*

# &#x20;  !.env.example

# 

# If you accidentally staged .env, remove it from Git tracking before pushing:

# 

# &#x20;  git restore --staged .env

# 

# If .env was previously committed to Git history, simply deleting it from the

# working folder is NOT enough. Its secrets should be rotated/replaced and the

# Git history should be cleaned before making the repository public.

# 

# RECOMMENDED .env.example

# \------------------------

# For a public GitHub repository, create a safe example file named:

# 

# &#x20;  .env.example

# 

# with placeholder values such as:

# 

# &#x20;  MAIL\_HOST=smtp.gmail.com

# &#x20;  MAIL\_PORT=587

# &#x20;  MAIL\_USERNAME=

# &#x20;  MAIL\_PASSWORD=

# &#x20;  MAIL\_FROM\_ADDRESS=

# &#x20;  MAIL\_FROM\_NAME=LuxeStay Hotel

# 

# &#x20;  STRIPE\_SECRET\_KEY=

# &#x20;  STRIPE\_PUBLISHABLE\_KEY=

# &#x20;  STRIPE\_WEBHOOK\_SECRET=

# 

# Do not put real passwords, API keys, or private tokens in this file.

# 

# LOCAL DEVELOPMENT QUICK START

# \-----------------------------

# 1\. Install PHP.

# 2\. Install MySQL/MariaDB.

# 3\. Install Composer.

# 4\. Clone/download the project.

# 5\. Run:

# 

# &#x20;     composer install

# 

# 6\. Create database:

# 

# &#x20;     hotel\_management\_new

# 

# 7\. Import:

# 

# &#x20;     database/hotel\_management.sql

# 

# 8\. Create/configure local .env.

# 9\. Check config/database.php.

# 10\. Start the server:

# 

# &#x20;     php -S localhost:8000

# 

# 11\. Open:

# 

# &#x20;     http://localhost:8000/index.php

# 

# PROJECT STATUS

# \--------------

# This README describes the current LuxeStay project structure and local

# development workflow. Keep this document updated if the project architecture,

# database name, required services, or deployment process changes.

# 

# END

# 

