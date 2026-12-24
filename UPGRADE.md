# Version 6 patch — Direct profile picture editor in Worker Directory

This patch uses the existing Version 6 source files, retaining the previously requested removal of the Work Subcategory field. It introduces one additive migration that adds nullable profile_photo_path and profile_photo_mime to the workers table.

1. Stop Laravel (Ctrl+C). Back up your project, MySQL database, .env and storage/app/private (including worker photos if any).
2. Extract the patch ZIP into your existing Version 6 project root (the folder with artisan). It can be applied whether or not the earlier no-subcategory patch has been installed. If you have manually edited the CATS list in public/assets/app.js or CATEGORIES in app/Services/WageCalculator.php, retain the customized list in both while merging the replacement source. This patch is not meant for Version 7 with the separate Work Categories database module.
3. Run:

   ```bash
   php artisan migrate
   php artisan optimize:clear
   php artisan serve
   ```

   Do not run migrate:fresh or db:seed. The migration adds only two nullable worker columns, so existing records remain intact. If you have already applied the earlier worker profile migration, no new migration is needed.
4. Hard refresh Ctrl+F5, sign in as administrator, open Workers & Rates, and click the circular avatar/initials with a small camera badge beside a worker’s name. This opens a dedicated picture-only dialog. Add worker and Edit worker still support optional photos as well.
5. Select a JPEG, PNG or WebP photo, review the preview, and click Save photo (or Save worker in the full edit dialog). The shortcut updates only photo fields, not the worker’s rates, project or name. Leave blank to keep existing photos or initials. Use Remove photo for removal, and Restore previous photo to undo pending changes before saving.

The upload is limited to 10 MB at browser selection and is compressed before submission; the server accepts validated images up to 1.8 MB and 4000×4000 pixels. New/updated images are stored privately under storage/app/private/worker-profile-photos. No storage:link command is needed. Only administrators may change worker records; authenticated workspace users may see the current pictures of workers, as they can already see worker records. Prior reports show the worker’s current profile picture (not a snapshot). Removing or replacing a photo deletes the old file after saving. The evidence photo requirement and separate project summaries are unchanged.

Frontend syntax and behavior tests passed; run `node tests/js/required-evidence.test.cjs`, `node tests/js/project-summary.test.cjs`, `node tests/js/worker-profile.test.cjs` locally if Node.js is installed. The included Laravel PHP feature tests and migration still need to be run locally.
