# 🌱 PlantMate

PlantMate is a full-stack gardening management application designed to help users track plant growth, manage garden areas, and maintain detailed notes throughout the growing season.

---

## 🚀 Tech Stack

- **Backend:** Laravel (REST API)
- **Frontend:** Next.js (React + Tailwind CSS)
- **Database:** SQLite (development)

---

## 📦 Features (MVP)

- Manage gardens and growing areas
- Track plantings (what is planted, when, expected harvest)
- Edit plantings (status, reseeding, updates)
- Notes system (create, view, archive)
- Basic plant “encyclopedia” preview
- Clean mobile-first UI

---

## 🧠 Core Idea

PlantMate is not just a planner — it is a **digital garden diary**:

- Track what you planted
- Record observations
- Improve future seasons

---

## 📁 Project Structure

```
PlantMate/
├── plantmate/           # Laravel API
├── plantmate-frontend/  # Next.js frontend
```

---

## ⚙️ Setup

### Backend (Laravel)

```bash
cd plantmate
composer install
cp .env.example .env
php artisan key:generate
php artisan migrate --seed
php artisan serve
```

---

### Frontend (Next.js)

```bash
cd plantmate-frontend
npm install
npm run dev
```

---

## 🔌 API

Runs on:

```
http://127.0.0.1:8000/api
```

---

## 🌍 Future Plans

- Plant encyclopedia via external API
- Notes timeline
- Seasonal analytics
- Multi-user support
- Mobile app

---

## 👨‍💻 Author

Siniša Nikolić
Full-stack developer
🌐 https://nikolic.dev
