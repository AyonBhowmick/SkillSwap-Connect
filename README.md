# SkillSwap Connect

A web-based **skill exchange and paid learning platform** that connects learners and mentors. Users can learn new skills by exchanging skills they already have, or through paid learning sessions when an exchange isn't available.

---

## ✨ Features

### 👩‍🎓 Learner
- Browse available skills
- Request a skill from a mentor (exchange or paid)
- Track request status: Pending / Accepted / Rejected
- Communicate with mentors
- Get a certificate after completing a course

### 🧑‍🏫 Mentor
- Offer and manage professional skills
- View learner requests
- Accept or reject exchange and paid requests

### 🛡️ Admin
- Activate / deactivate users and change roles
- Approve new courses (a mentor's course is shown to learners only after approval)
- Review requests and resolve disputes
- Track overall platform activity

### 🔐 General
- Sign up as Learner or Mentor, with login and password recovery (email + registered phone number)
- Passwords stored as bcrypt hashes; all forms CSRF-protected
- Role-based access (Learner, Mentor, Admin)

---

## 🛠️ Tech Stack
- **Frontend:** HTML, CSS, JavaScript
- **Backend:** PHP
- **Database:** MongoDB (`skillswap_db`) via the `mongodb/mongodb` PHP library
- **Tools:** XAMPP, Git & GitHub

---

## 🚀 How to Run

**Requirements:** PHP 8.1+ with the `mongodb` extension, MongoDB server, Composer, and Apache (XAMPP works) or `php -S`.

1. Clone the repository (for XAMPP, into `htdocs`):
   ```bash
   git clone https://github.com/AyonBhowmick/SkillSwap-Connect.git
   cd SkillSwap-Connect
   ```
2. Install and start MongoDB (Community Server), and enable the PHP `mongodb` extension (`pecl install mongodb`, or the DLL on Windows/XAMPP).
3. Install the PHP library:
   ```bash
   composer install
   ```
4. Create indexes and the default admin (safe to run again):
   ```bash
   php database/setup.php
   ```
   Connection defaults: `mongodb://127.0.0.1:27017`, database `skillswap_db`. Override with the `MONGO_URI` / `DB_NAME` environment variables (see `db.php`).
5. Default admin login: `admin@gmail.com` / `admin1234`. Change it after the first login.
6. Open the project in your browser:
   ```
   http://localhost/SkillSwap-Connect
   ```

---

## ☁️ Deploy to Vercel

The app runs on Vercel as a **container image** (`Dockerfile.vercel`: PHP 8.4 + Apache + the `mongodb` extension). Sessions are stored in MongoDB, so it works across Vercel's stateless instances.

1. **Database:** create a MongoDB Atlas cluster. Either add the *MongoDB Atlas* integration from the Vercel Marketplace (it sets `MONGODB_URI`), or create it on atlas.mongodb.com and copy the connection string. In Atlas *Network Access*, allow Vercel to connect (`0.0.0.0/0`, or Vercel's static IPs on Pro).
2. **Environment variables** in the Vercel project: `MONGODB_URI` (required), `DB_NAME` (optional, default `skillswap_db`).
3. **Create indexes + admin once**, from your computer, against Atlas:
   ```bash
   MONGODB_URI="mongodb+srv://..." php database/setup.php
   ```
4. **Deploy:** push to the GitHub repo connected to Vercel, or run:
   ```bash
   vercel deploy --prod
   ```
5. Log in as `admin@gmail.com` / `admin1234` and change the password.

`vendor/`, `database/` and `docker/` are blocked from the web inside the container.

---

## 📸 Screenshots

| | |
|---|---|
| ![Screenshot 1](SS/Screenshot%202026-10-03%20033230.png) | ![Screenshot 2](SS/Screenshot%202026-10-03%20033302.png) |
| ![Screenshot 3](SS/Screenshot%202026-10-03%20033317.png) | ![Screenshot 4](SS/Screenshot%202026-10-03%20033329.png) |
| ![Screenshot 5](SS/Screenshot%202026-10-03%20033424.png) | ![Screenshot 6](SS/Screenshot%202026-10-03%20033450.png) |
| ![Screenshot 7](SS/Screenshot%202026-10-03%20033518.png) | ![Screenshot 8](SS/Screenshot%202026-10-03%20033641.png) |
| ![Screenshot 9](SS/Screenshot%202026-10-03%20033710.png) | |

---

## 📂 Project Files
| File | Purpose |
|---|---|
| `index.php` | Home page |
| `signup.php`, `login.php`, `logout.php`, `forgot_password.php` | Authentication |
| `learner.php`, `browser.php` | Learner dashboard and skill browsing |
| `mentor.php` | Mentor dashboard |
| `admin.php`, `admin_users.php`, `admin_manage_skills.php`, `admin_requests.php` | Admin panel |
| `certificate.php` | Certificate generation |
| `db.php` | Database connection |
| `sql_query` | SQL to create the database tables |

---

## 🧩 Challenges
- Designing a role-based system (Learner, Mentor, Admin)
- Managing skill request workflows and statuses
- Secure authentication and access control
- Coordinating teamwork with Git and GitHub

## 🔮 Future Improvements
- Real-time chat using WebSockets
- Online payment gateway integration
- Skill rating and review system
- Fully responsive, mobile-friendly UI

---

## 👥 Team
- Ayon Kumar Bhowmick Ovi
- Golam Iffat Rahman Farah
- Mst. Sharaf Anika Esha
