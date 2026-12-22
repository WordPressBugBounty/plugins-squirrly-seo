<?php
defined( 'ABSPATH' ) || die( 'Cheatin\' uh?' );
if ( ! isset( $view ) ) {
	return;
}

/**
 * Google Indexing API screen (tab of LLM Indexing)
 *
 * Called from the Indexnow controller
 */

/** @var SQ_Models_GoogleIndexing $gi */
$gi        = SQ_Classes_ObjController::getClass( 'SQ_Models_GoogleIndexing' );
$has_key   = $gi->hasKey();
$conflict  = $gi->getConflict();
$types_sel = (array) SQ_Classes_Helpers_Tools::getOption( 'google_indexing_post_type' );
?>
<div id="sq_wrap">
	<?php $view->show_view( 'Blocks/Toolbar' ); ?>
	<?php do_action( 'sq_notices' ); ?>

    <div id="sq_content" class="d-flex flex-row bg-white my-0 p-0 m-0">
		<?php
		if ( ! SQ_Classes_Helpers_Tools::userCan( 'sq_manage_settings' ) ) {
			echo '<div class="col-12 alert alert-success text-center m-0 p-3">' . esc_html__( "You do not have permission to access this page. You need Squirrly SEO Admin role.", 'squirrly-seo' ) . '<a href="https://howto.squirrly.co/ht_kb/squirrly-user-roles/#error" target="_blank"><i class="fa-solid fa-question-circle m-0 px-2" style="display: inline;"></i></a></div>';

			return;
		}
		?>
		<?php $view->show_view( 'Blocks/Menu' ); ?>
        <div class="d-flex flex-row flex-nowrap flex-grow-1 bg-light m-0 p-0">
            <div class="flex-grow-1 sq_flex m-0 p-0 px-4 pb-4">
				<?php do_action( 'sq_form_notices' ); ?>

                <div class="sq_breadcrumbs my-4"><?php SQ_Classes_ObjController::getClass( 'SQ_Models_Menu' )->showBreadcrumbs( SQ_Classes_Helpers_Tools::getValue( 'page' ) . '/' . SQ_Classes_Helpers_Tools::getValue( 'tab', 'google' ) ) ?></div>

                <h3 class="mt-4 card-title">
					<?php echo esc_html__( "Google Indexing", 'squirrly-seo' ); ?>
                    <div class="sq_help_question d-inline">
                        <a href="https://howto.squirrly.co/kb/google-indexing-api/" target="_blank"><i class="fa-solid fa-question-circle"></i></a>
                    </div>
                </h3>

                <div class="col-7 small m-0 p-0">
					<?php echo esc_html__( "Send pages to Google with your own Google service account. The requests go from this site straight to Google: the key stays on this site and nothing passes through Squirrly Cloud.", 'squirrly-seo' ); ?>
                </div>

                <div class="col-12 alert alert-warning m-0 p-2 px-3 my-4">
                    <i class="fa-solid fa-circle-info"></i>
					<?php echo ' ' . esc_html__( "Google allows the Indexing API only for pages with Job Posting markup, or Livestream (BroadcastEvent inside a VideoObject) markup. By default Squirrly sends only those pages. Google says its default limit is 200 requests a day, but a new Google Cloud project can start with 0: then you must ask Google for quota in Google Cloud (IAM & Admin > Quotas).", 'squirrly-seo' ); ?>
                </div>

				<?php if ( $has_key && ( $noquota = get_transient( 'sq_gi_noquota' ) ) ) { ?>
                    <div class="col-12 alert alert-danger m-0 p-2 px-3 mb-4">
						<?php echo esc_html( $noquota ); ?>
                        <a href="https://cloud.google.com/docs/quotas/help/request_increase" target="_blank"><?php echo esc_html__( "How to request more quota", 'squirrly-seo' ); ?></a>
                    </div>
				<?php } ?>

				<?php if ( $conflict ) { ?>
                    <div class="col-12 alert alert-danger m-0 p-2 px-3 mb-4">
						<?php echo esc_html( sprintf( __( "%s is active and already sends pages to the Google Indexing API. Squirrly does not send automatically while it is active, so the daily limit is not used twice. You can still submit URLs by hand here.", 'squirrly-seo' ), $conflict ) ); ?>
                    </div>
				<?php } ?>

				<?php if ( ! function_exists( 'openssl_sign' ) ) { ?>
                    <div class="col-12 alert alert-danger m-0 p-2 px-3 mb-4">
						<?php echo esc_html__( "The PHP OpenSSL extension is missing on this server. Google needs it to sign the requests. Ask your host to enable it.", 'squirrly-seo' ); ?>
                    </div>
				<?php } ?>

				<?php if ( ! $gi->isEnvironmentAllowed() ) { ?>
                    <div class="col-12 alert alert-info m-0 p-2 px-3 mb-4">
						<?php echo esc_html__( "This site is set to discourage search engines, or it is a local or staging site. Pages are not sent automatically from here.", 'squirrly-seo' ); ?>
                    </div>
				<?php } ?>

                <div id="sq_seosettings" class="col-12 p-0 m-0">

                    <!-- 1. The key -->
                    <div class="col-12 p-0 m-0 my-4">
                        <h3 class="mt-2 card-title"><?php echo esc_html__( "1. Service account key", 'squirrly-seo' ); ?></h3>

						<?php if ( $has_key ) { ?>
                            <div class="col-12 row p-0 m-0 my-3">
                                <div class="col-4 p-0 pr-3 font-weight-bold">
									<?php echo esc_html__( "Connected key", 'squirrly-seo' ); ?>:
                                    <div class="small text-black-50 my-1"><?php echo esc_html__( "Add this email as an Owner of your site in Google Search Console (Settings > Users and permissions > Add user > Owner).", 'squirrly-seo' ); ?></div>
                                </div>
                                <div class="col-8 p-0">
                                    <input type="text" readonly class="form-control bg-input" value="<?php echo esc_attr( $gi->getClientEmail() ); ?>"/>
                                    <div class="small text-black-50 my-1">
										<?php echo $gi->getKeySource() === 'constant' ? esc_html__( "The key comes from SQ_GOOGLE_INDEXING_KEY in wp-config.php. Squirrly does not store a copy.", 'squirrly-seo' ) : esc_html__( "The key is saved on this site and is never shown again, exported or sent anywhere.", 'squirrly-seo' ); ?>
                                    </div>
                                    <div class="d-flex flex-row my-2">
                                        <form method="POST" class="mr-2">
											<?php SQ_Classes_Helpers_Tools::setNonce( 'sq_googleindexing_check' ); ?>
                                            <input type="hidden" name="action" value="sq_googleindexing_check"/>
                                            <button type="submit" class="btn btn-primary btn-sm"><?php echo esc_html__( "Check connection", 'squirrly-seo' ); ?></button>
                                        </form>
										<?php if ( $gi->getKeySource() === 'database' ) { ?>
                                            <form method="POST">
												<?php SQ_Classes_Helpers_Tools::setNonce( 'sq_googleindexing_remove' ); ?>
                                                <input type="hidden" name="action" value="sq_googleindexing_remove"/>
                                                <button type="submit" class="btn btn-light btn-sm" onclick="return confirm('<?php echo esc_js( __( "Remove the key from this site?", 'squirrly-seo' ) ); ?>');"><?php echo esc_html__( "Remove key", 'squirrly-seo' ); ?></button>
                                            </form>
										<?php } ?>
                                    </div>
                                </div>
                            </div>
						<?php } ?>

						<?php if ( ! $has_key || $gi->getKeySource() === 'database' ) { ?>
                            <form method="POST" enctype="multipart/form-data">
								<?php SQ_Classes_Helpers_Tools::setNonce( 'sq_googleindexing_key' ); ?>
                                <input type="hidden" name="action" value="sq_googleindexing_key"/>
                                <div class="col-12 row p-0 m-0 my-3">
                                    <div class="col-4 p-0 pr-3 font-weight-bold">
										<?php echo $has_key ? esc_html__( "Replace the key", 'squirrly-seo' ) : esc_html__( "Paste the JSON key", 'squirrly-seo' ); ?>:
                                        <div class="small text-black-50 my-1"><?php echo esc_html__( "In Google Cloud: create a project, enable \"Web Search Indexing API\", create a Service Account and add a JSON key. Paste the whole file here or upload it.", 'squirrly-seo' ); ?></div>
                                    </div>
                                    <div class="col-8 p-0">
                                        <textarea name="sq_gi_json" rows="5" class="form-control" autocomplete="off" placeholder='{"type": "service_account", ...}'></textarea>
                                        <div class="my-2"><input type="file" name="sq_gi_file" accept=".json,application/json"/></div>
                                        <button type="submit" class="btn btn-primary btn-sm"><?php echo esc_html__( "Save key", 'squirrly-seo' ); ?></button>
                                    </div>
                                </div>
                            </form>
						<?php } ?>
                    </div>

					<?php if ( $has_key ) { ?>

                        <!-- 2. What to send -->
                        <div class="col-12 p-0 m-0 my-4">
                            <h3 class="mt-2 card-title"><?php echo esc_html__( "2. What to send", 'squirrly-seo' ); ?></h3>
                            <form method="POST">
								<?php SQ_Classes_Helpers_Tools::setNonce( 'sq_googleindexing_settings' ); ?>
                                <input type="hidden" name="action" value="sq_googleindexing_settings"/>

                                <div class="col-12 row p-0 m-0 my-3">
                                    <div class="col-4 p-0 pr-3 font-weight-bold">
                                        <label for="google_indexing_post_type"><?php echo esc_html__( "Send automatically", 'squirrly-seo' ); ?>:</label>
                                        <div class="small text-black-50 my-1"><?php echo esc_html__( "A published page of these post types is sent when it is published or its content changes, and a deleted page is reported as removed. Pages set to noindex and password-protected pages are never sent. Leave empty to send only by hand.", 'squirrly-seo' ); ?></div>
                                    </div>
                                    <div class="col-8 p-0 m-0 form-group">
                                        <select id="google_indexing_post_type" multiple name="google_indexing_post_type[]" class="selectpicker form-control bg-input mb-1" data-live-search="true">
											<?php
											foreach ( get_post_types( array( 'public' => true ), 'objects' ) as $type => $obj ) {
												//media files and builder templates are not pages Google can use
												if ( $type === 'attachment' || strpos( $type, 'elementor_' ) === 0 || strpos( $type, 'e-' ) === 0 ) {
													continue;
												}
												$label = ! empty( $obj->labels->singular_name ) ? $obj->labels->singular_name : ucfirst( $type );
												echo '<option value="' . esc_attr( $type ) . '" ' . ( in_array( $type, $types_sel, true ) ? 'selected="selected"' : '' ) . '>' . esc_html( $label ) . '</option>';
											}
											?>
                                        </select>
                                    </div>
                                </div>

                                <div class="col-12 row p-0 m-0 my-3">
                                    <div class="col-4 p-0 pr-3 font-weight-bold">
                                        <label for="google_indexing_any"><?php echo esc_html__( "Pages without Job Posting markup", 'squirrly-seo' ); ?>:</label>
                                    </div>
                                    <div class="col-8 p-0 m-0">
                                        <label class="m-0"><input type="checkbox" id="google_indexing_any" name="google_indexing_any" value="1" <?php checked( SQ_Classes_Helpers_Tools::getOption( 'google_indexing_any' ) ); ?>/>
											<?php echo esc_html__( "Send every page of the selected post types", 'squirrly-seo' ); ?></label>
                                        <div class="small text-black-50 my-1"><?php echo esc_html__( "This goes beyond what Google allows for the Indexing API. Google can ignore these requests or withdraw access to the API for your project. You use it at your own risk. Leave it off to send only pages with Job Posting markup.", 'squirrly-seo' ); ?></div>
                                    </div>
                                </div>

                                <div class="col-12 my-3 p-0">
                                    <button type="submit" class="btn rounded-0 btn-primary btn-lg m-0 px-5"><?php echo esc_html__( "Save Settings", 'squirrly-seo' ); ?></button>
                                </div>
                            </form>
                        </div>

                        <!-- 3. Send by hand -->
                        <div class="col-12 p-0 m-0 my-4">
                            <h3 class="mt-2 card-title"><?php echo esc_html__( "3. Send URLs by hand", 'squirrly-seo' ); ?></h3>
                            <form method="POST">
								<?php SQ_Classes_Helpers_Tools::setNonce( 'sq_googleindexing_submit' ); ?>
                                <input type="hidden" name="action" value="sq_googleindexing_submit"/>
                                <div class="col-12 row p-0 m-0 my-3">
                                    <div class="col-4 p-0 pr-3 font-weight-bold">
										<?php echo esc_html__( "URLs", 'squirrly-seo' ); ?>:
                                        <div class="small text-black-50 my-1"><?php echo esc_html__( "One URL per line, up to 100, from this site. Updates and removals use the daily limit; Get status does not.", 'squirrly-seo' ); ?></div>
                                    </div>
                                    <div class="col-8 p-0">
                                        <textarea name="urls" rows="4" class="form-control" placeholder="<?php echo esc_url( home_url( '/' ) ); ?>"></textarea>
                                        <select name="api_action" class="form-control bg-input my-2">
                                            <option value="update"><?php echo esc_html__( "Update URL (the page is new or changed)", 'squirrly-seo' ); ?></option>
                                            <option value="delete"><?php echo esc_html__( "Remove URL (the page returns 404/410 or noindex)", 'squirrly-seo' ); ?></option>
                                            <option value="status"><?php echo esc_html__( "Get status (was it sent to Google?)", 'squirrly-seo' ); ?></option>
                                        </select>
                                        <button type="submit" class="btn btn-primary btn-sm"><?php echo esc_html__( "Send to Google", 'squirrly-seo' ); ?></button>
                                    </div>
                                </div>
                            </form>
                        </div>

                        <!-- 4. Limit and log -->
                        <div class="col-12 p-0 m-0 my-4">
                            <h3 class="mt-2 card-title"><?php echo esc_html__( "4. Daily limit and history", 'squirrly-seo' ); ?></h3>
                            <div class="col-12 small m-0 p-0 my-2">
								<?php echo esc_html( sprintf( __( "Used today: %1\$d of %2\$d requests. The limit resets at midnight Pacific Time.", 'squirrly-seo' ), $gi->getQuotaUsed(), $gi->getQuotaLimit() ) ); ?>
                            </div>
							<?php $log = array_reverse( array_slice( $gi->getLog(), - 20 ) ); ?>
							<?php if ( ! empty( $log ) ) { ?>
                                <div class="col-12 text-right m-0 p-0 my-1">
                                    <form method="POST">
										<?php SQ_Classes_Helpers_Tools::setNonce( 'sq_googleindexing_clear' ); ?>
                                        <input type="hidden" name="action" value="sq_googleindexing_clear"/>
                                        <button type="submit" class="btn btn-light btn-sm"><?php echo esc_html__( "Clear log", 'squirrly-seo' ); ?></button>
                                    </form>
                                </div>
                                <table class="table table-striped table-hover">
                                    <thead>
                                    <tr>
                                        <th style="width: 45%;" scope="col"><?php echo esc_html__( "URL", 'squirrly-seo' ); ?></th>
                                        <th style="width: 30%;" scope="col"><?php echo esc_html__( "Result", 'squirrly-seo' ); ?></th>
                                        <th style="width: 25%;" scope="col"><?php echo esc_html__( "Date", 'squirrly-seo' ); ?></th>
                                    </tr>
                                    </thead>
                                    <tbody>
									<?php foreach ( $log as $row ) { ?>
                                        <tr>
                                            <td><?php echo esc_html( $row['url'] ); ?>
                                                <em class="small text-black-50">(<?php echo esc_html( $row['action'] ); ?><?php echo empty( $row['manual'] ) ? ', ' . esc_html__( "automatic", 'squirrly-seo' ) : ''; ?>)</em></td>
                                            <td><?php echo esc_html( $row['status'] ? $row['status'] : '-' ); ?> <em>(<?php echo esc_html( $row['message'] ); ?>)</em></td>
                                            <td><?php echo esc_html( wp_date( get_option( 'date_format' ) . ' ' . get_option( 'time_format' ), (int) $row['time'] ) ); ?></td>
                                        </tr>
									<?php } ?>
                                    </tbody>
                                </table>
							<?php } ?>
                        </div>

					<?php } ?>
                </div>

				<?php SQ_Classes_ObjController::getClass( 'SQ_Core_BlockKnowledgeBase' )->init(); ?>
            </div>
            <div class="sq_col_side bg-white">
                <div class="col-12 m-0 p-0 sq_sticky"></div>
            </div>
        </div>
    </div>
</div>
