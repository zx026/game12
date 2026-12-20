UDAAN & RANG KHEL + BHARATPE DEPOSIT
=====================================

KYA CHAHIYE
- PHP 8.0+ with pdo_sqlite AND curl extension

UPLOAD KAISE KAREIN
1. Sab files upload karo (public_html/game/)
2. db.php kholo → INVITE_CODE set karo
3. login.php → pehla account banao (= admin)
4. admin.php kholo → BharatPe settings daalo → Test

BHARATPE SETUP (admin panel se)
- Merchant ID: 53177293
- Token: 6d1a5fa30fdb4cf8821994c1da547f13
- Points/₹: 1 (ya jo chaho)
- QR image URL + UPI ID (optional, par recommended)
- Endpoint: default theek hai

USER DEPOSIT FLOW
1. User deposit.php kholta hai
2. QR/UPI se pay karta hai
3. UTR submit karta hai
4. Admin panel: "Approve (verify)" = BharatPe se live check
   "Force Approve" = bina verify
   "Reject" = reject
5. Approve → points add

UTR PROTECTION
- Har UTR globally unique hai (ek baar use = hamesha blocked)
- Same user ho ya doosra — dobara use nahi ho sakta
- Rejected UTR bhi blocked rehta hai

ADMIN FORCE POWERS
- Colour result force (mode+idx+result)
- Pending bet force win/lose
- Crash point force (per user, next round)
- Live crash point badlo (set ya instant crash=1.00)
- Bet/crash payout seedha edit

SECURITY
- data/ folder public_html ke BAHAR rakho
- HTTPS on rakho
- Token kisi ko mat do

LEGAL
India mein real-money gambling laws state-by-state alag hain.
Deposit ke saath ye real-money gaming ban sakta hai.
Apni state ke laws check karlo before going live.
