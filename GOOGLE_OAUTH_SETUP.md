# Google OAuth Setup Guide

This guide will help you set up Google Sign-In functionality for your application.

## Backend Setup

1. **Install Laravel Socialite** (already done):
   ```bash
   composer require laravel/socialite
   ```

2. **Configure Google OAuth in your `.env` file**:
   ```env
   GOOGLE_CLIENT_ID=your_google_client_id_here
   GOOGLE_CLIENT_SECRET=your_google_client_secret_here
   GOOGLE_REDIRECT_URI=http://localhost:8000/api/auth/google/callback
   ```

3. **Google OAuth routes are already configured** in `backend/routes/api.php`:
   - `GET /api/auth/google` - Redirect to Google OAuth
   - `GET /api/auth/google/callback` - Handle Google OAuth callback
   - `POST /api/auth/google/login` - Handle Google Sign-In with access token

## Frontend Setup

1. **Create `.env.local` file** in the frontend directory:
   ```env
   NEXT_PUBLIC_GOOGLE_CLIENT_ID=your_google_client_id_here
   ```

2. **Google OAuth is already integrated** in the login page with:
   - Google Sign-In button
   - Automatic user creation/login
   - Token-based authentication

## Google Console Setup

1. **Go to Google Cloud Console**:
   - Visit https://console.cloud.google.com/
   - Create a new project or select existing one

2. **Enable Google+ API**:
   - Go to "APIs & Services" > "Library"
   - Search for "Google+ API" and enable it

3. **Create OAuth 2.0 credentials**:
   - Go to "APIs & Services" > "Credentials"
   - Click "Create Credentials" > "OAuth 2.0 Client IDs"
   - Choose "Web application"
   - Add authorized redirect URIs:
     - `http://localhost:8000/api/auth/google/callback` (for development)
     - `https://yourdomain.com/api/auth/google/callback` (for production)

4. **Copy the credentials**:
   - Copy the Client ID and Client Secret
   - Add them to your `.env` files

## Features

- ✅ Google Sign-In button on login page
- ✅ Automatic user creation for new Google users
- ✅ Seamless login for existing Google users
- ✅ No additional database fields required
- ✅ Token-based authentication
- ✅ Email verification automatically set for Google users

## Usage

1. Users can click the "Sign in with Google" button on the login page
2. They'll be redirected to Google's OAuth consent screen
3. After authorization, they'll be automatically logged in
4. New users will have accounts created automatically
5. Existing users will be logged in directly

## Security Notes

- Google users get a default phone number (0000000000) and random password
- Email verification is automatically set to true for Google users
- All Google users are treated as verified users
- The system uses Google's secure OAuth 2.0 flow 