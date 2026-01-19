# TODO: Fix Profile and Assets Issues

## Issues Identified:
1. **Assets not loading**: Code references "assets/logo_siskatrabaru.png" but file is "logo_siskatrabaru.jpg"
2. **Database inconsistencies**: Passwords stored as plain text but login expects hashed passwords
3. **Missing database columns**: 'is_active' and 'last_login' columns missing

## Tasks:
- [x] Fix asset file extensions in profile_buyer.php
- [x] Fix asset file extensions in profile_seller.php
- [x] Fix asset file extensions in login.php
- [x] Fix asset file extensions in dashboard.php
- [x] Add missing database columns (is_active, last_login, full_name)
- [x] Update password hashing in database
- [x] Test profile access (Database fixes applied, assets corrected)
