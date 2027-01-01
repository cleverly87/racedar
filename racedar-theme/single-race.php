<?php
defined( 'ABSPATH' ) || exit;
get_header();

while ( have_posts() ) :
	the_post();
	$r        = racedar_race_data( get_post() );
	$id       = get_the_ID();
	$top5     = racedar_parse_top5( get_post_meta( $id, 'rd_top5', true ) );
	$field    = racedar_latest_field( $id );
	$headline = $r['headline'];
	$long     = in_array( $headline, array( 'half', 'marathon', '10mile' ), true );
	$fee      = get_post_meta( $id, 'rd_fee', true );
	$record   = get_post_meta( $id, 'rd_course_record', true );
	$org_url  = racedar_go_url( $id, 'site' );
	$elite    = racedar_go_url( $id, 'elite' );
	$series   = get_post_meta( $id, 'rd_pro_series', true );
	$months   = array( 1 => 'Jan', 'Feb', 'Mar', 'Apr', 'May', 'Jun', 'Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec' );
	$date_txt = $r['date'] ? wp_date( 'j M Y', strtotime( $r['date'] ) ) : 'TBC' . ( $r['month'] ? ' (' . $months[ $r['month'] ] . ')' : '' );
	$estimate = $field && 'Road' === $r['type'] && 'other' !== $headline;
	$hints    = array( '5k' => '22:30', '10k' => '45:00', '10mile' => '1:10:00', 'half' => '1:45:00', 'marathon' => '3:45:00' );
	?>
	<div class="wrap" style="padding-top:28px">
		<nav aria-label="Breadcrumb" class="muted" style="font-size:14px;margin-bottom:20px">
			<?php if ( $r['pro'] ) : ?><a href="<?php echo esc_url( racedar_page_url( 'pro-races' ) ); ?>">Pro races</a><?php else : ?><a href="<?php echo esc_url( get_post_type_archive_link( 'race' ) ); ?>">Find a race</a><?php endif; ?> › <?php echo esc_html( implode( ' › ', array_filter( array( $r['region'], $r['title'] ) ) ) ); ?>
		</nav>

		<div class="section-head">
			<div style="max-width:760px">
				<div class="tag-row" style="margin-bottom:12px">
					<?php if ( $r['pro'] ) : ?><span class="rd-chip rd-chip--pro">Pro race<?php echo $series ? ' · ' . esc_html( $series ) : ''; ?></span><?php endif; ?>
					<?php if ( $r['type'] ) : ?><span class="<?php echo esc_attr( racedar_type_class( $r['type'] ) ); ?>"><?php echo esc_html( $r['type'] ); ?></span><?php endif; ?>
					<?php if ( $r['region'] ) : ?><span class="rd-chip"><?php echo esc_html( $r['region'] ); ?></span><?php endif; ?>
					<?php if ( $r['licensed'] ) : ?><span class="rd-chip">UKA / Welsh Athletics licensed</span><?php endif; ?>
					<?php if ( $r['fast'] ) : ?><span class="rd-chip" style="background:var(--orange-soft);color:var(--orange-text)">Fast field</span><?php endif; ?>
				</div>
				<h1 style="font-size:clamp(32px,5vw,48px)"><?php the_title(); ?></h1>
				<p style="font-size:18px;color:var(--ink-2);margin:12px 0 0"><?php echo esc_html( implode( ' · ', array_filter( array( $r['place'], $r['country'], $r['distance'], $r['date_note'] ) ) ) ); ?></p>
			</div>
			<div class="tag-row">
				<?php if ( $r['entry_url'] ) : ?><a class="rd-btn rd-btn--primary" href="<?php echo esc_url( $r['entry_url'] ); ?>" target="_blank" rel="<?php echo esc_attr( racedar_go_rel( $id, 'entry' ) ); ?>"><?php echo $r['pro'] ? 'Mass race entry' : "Enter on organiser's site"; ?></a><?php endif; ?>
				<?php if ( $org_url ) : ?><a class="rd-btn" href="<?php echo esc_url( $org_url ); ?>" target="_blank" rel="nofollow noopener">Race website</a><?php endif; ?>
			</div>
		</div>

		<div class="facts">
			<div class="fact"><small>Date</small><b><?php echo esc_html( $date_txt ); ?></b></div>
			<div class="fact"><small>Race type</small><b><?php echo esc_html( $r['type'] ?: '–' ); ?></b></div>
			<div class="fact"><small>Course record</small><b><?php echo esc_html( $record ?: '–' ); ?></b></div>
			<div class="fact"><small>Finishers last year</small><b><?php echo esc_html( $field ? number_format( $field['n'] ) : '–' ); ?></b></div>
			<div class="fact"><small>Entry fee</small><b><?php echo esc_html( $fee ?: '–' ); ?></b></div>
		</div>

		<div class="race-cols">
			<section class="rd-card" aria-labelledby="top5-h" id="rd-top5">
				<div class="section-head">
					<h2 id="top5-h" style="font-size:24px">Top 5 finishers</h2>
					<?php if ( $top5 ) : ?>
						<div class="pills" role="group" aria-label="Year">
							<?php $first = true; foreach ( array_keys( $top5 ) as $year ) : ?>
								<button type="button" class="rd-pill" data-year="<?php echo (int) $year; ?>" aria-pressed="<?php echo $first ? 'true' : 'false'; ?>"><?php echo (int) $year; ?></button>
							<?php $first = false; endforeach; ?>
						</div>
					<?php endif; ?>
				</div>
				<?php if ( $top5 ) : ?>
					<div class="pills" role="group" aria-label="Category" style="margin-top:16px">
						<button type="button" class="rd-pill" data-cat="W" aria-pressed="true">Women</button>
						<button type="button" class="rd-pill" data-cat="M" aria-pressed="false">Men</button>
					</div>
					<?php $first_year = array_key_first( $top5 ); foreach ( $top5 as $year => $cats ) : foreach ( array( 'W' => 'Women', 'M' => 'Men' ) as $cat => $cat_label ) : ?>
						<div class="top5-panel table-wrap" data-year="<?php echo (int) $year; ?>" data-cat="<?php echo esc_attr( $cat ); ?>"<?php echo ( $year === $first_year && 'W' === $cat ) ? '' : ' hidden'; ?>>
							<?php if ( empty( $cats[ $cat ] ) ) : ?>
								<p class="empty">No <?php echo esc_html( strtolower( $cat_label ) ); ?>'s results added for <?php echo (int) $year; ?> yet.</p>
							<?php else : ?>
								<table class="rd-table">
									<caption class="screen-reader-text"><?php echo esc_html( "$cat_label, $year" ); ?></caption>
									<thead><tr><th scope="col" style="width:10%">Pos</th><th scope="col" style="width:38%">Athlete</th><th scope="col" style="width:32%">Club</th><th scope="col" class="num" style="width:20%">Time</th></tr></thead>
									<tbody>
									<?php foreach ( $cats[ $cat ] as $row ) :
										$athlete = get_page_by_path( sanitize_title( $row[1] ), OBJECT, 'athlete' );
										?>
										<tr><th scope="row"><?php echo (int) $row[0]; ?></th>
										<td><?php if ( $athlete && 'publish' === $athlete->post_status ) : ?><a href="<?php echo esc_url( get_permalink( $athlete ) ); ?>"><?php echo esc_html( $row[1] ); ?></a><?php else : echo esc_html( $row[1] ); endif; ?></td>
										<td><?php echo esc_html( $row[2] ); ?></td><td class="num"><?php echo esc_html( $row[3] ); ?></td></tr>
									<?php endforeach; ?>
									</tbody>
								</table>
							<?php endif; ?>
						</div>
					<?php endforeach; endforeach; ?>
					<p class="muted" style="margin-top:12px">From the official results. Senior athletes only.</p>
				<?php else : ?>
					<p class="empty" style="margin-top:16px">Past results haven't been added for this race yet.</p>
				<?php endif; ?>
				<?php $results_url = get_post_meta( $id, 'rd_results_url', true ); if ( $results_url ) : ?>
					<p style="margin:12px 0 0"><a class="rd-btn" href="<?php echo esc_url( $results_url ); ?>" target="_blank" rel="nofollow noopener">Full results ↗</a></p>
				<?php endif; ?>
			</section>

			<aside>
				<section class="rd-card" aria-labelledby="finish-h">
					<h2 id="finish-h" style="font-size:20px">Where would you finish?</h2>
					<?php if ( $estimate ) : ?>
						<p style="color:var(--ink-2);font-size:14px;margin:6px 0 14px">In <?php echo (int) $field['year']; ?>, <?php echo esc_html( number_format( $field['n'] ) ); ?> runners finished. Half the field was under <?php echo esc_html( racedar_format_time( $field['t'][3] ) ); ?>. Enter your time to see roughly where you would have placed.</p>
						<form id="rd-estimate" class="tag-row" style="align-items:flex-end" data-field="<?php echo esc_attr( wp_json_encode( $field ) ); ?>">
							<div class="field" style="flex:1 1 140px"><label for="rd-time">Your time</label><input id="rd-time" inputmode="numeric" placeholder="<?php echo esc_attr( $hints[ $headline ] ?? '45:00' ); ?>" style="min-width:0"></div>
							<button type="submit" class="rd-btn rd-btn--dark">Check</button>
						</form>
						<div class="estimate" id="rd-estimate-out" role="status" hidden><b></b><span></span></div>
						<p class="muted" id="rd-estimate-err" role="alert" hidden>Enter a time like <?php echo esc_html( $hints[ $headline ] ?? '45:00' ); ?>.</p>
						<div class="spread" aria-hidden="true"><?php foreach ( array( 8, 22, 48, 78, 100, 84, 56, 30, 14 ) as $h ) : ?><i style="height:<?php echo (int) $h; ?>%"></i><?php endforeach; ?><span class="spread__mark" id="rd-mark" hidden></span></div>
						<div class="stat__row" style="margin-top:6px"><span>Faster</span><span>Slower</span></div>
						<p class="muted">An estimate from last year's finishing times. Most accurate for bigger fields.</p>
					<?php elseif ( $field ) : ?>
						<p style="color:var(--ink-2)"><?php echo esc_html( number_format( $field['n'] ) ); ?> finished in <?php echo (int) $field['year']; ?>. Half the field was under <?php echo esc_html( racedar_format_time( $field['t'][3] ) ); ?>.</p>
					<?php else : ?>
						<p style="color:var(--ink-2)"><?php echo 'Road' === $r['type'] ? "Last year's finishing times haven't been added yet." : 'Not available for ' . esc_html( strtolower( $r['type'] ?: 'this kind of' ) ) . ' races. Positions depend on the event and age group rather than one big field.'; ?></p>
					<?php endif; ?>
				</section>
				<?php $contacts = $r['pro'] ? racedar_parse_contacts( get_post_meta( $id, 'rd_pro_contacts', true ) ) : array(); ?>
				<?php if ( $r['pro'] ) : ?>
					<section class="rd-card" aria-labelledby="elite-h">
						<h2 id="elite-h" style="font-size:20px">Elite entry</h2>
						<p style="color:var(--ink-2)"><?php echo esc_html( racedar_elite_route_label( $id ) ); ?>.</p>
						<?php if ( get_post_meta( $id, 'rd_elite_notes', true ) ) : ?><p style="color:var(--ink-2)"><?php echo esc_html( get_post_meta( $id, 'rd_elite_notes', true ) ); ?></p><?php endif; ?>
						<div class="tag-row">
							<?php if ( $elite ) : ?><a class="rd-btn rd-btn--dark" href="<?php echo esc_url( $elite ); ?>" target="_blank" rel="nofollow noopener">Elite entry page</a><?php endif; ?>
							<a class="rd-btn rd-btn--primary" href="<?php echo esc_url( add_query_arg( 'race', $id, racedar_page_url( 'pro-races' ) ) . '#enquire' ); ?>">Ask us about elite entry</a>
						</div>
					</section>
				<?php endif; ?>
				<?php if ( $contacts ) : ?>
					<section class="rd-card" aria-labelledby="contacts-h">
						<h2 id="contacts-h" style="font-size:20px">Race contacts</h2>
						<ul class="contact-list">
							<?php foreach ( $contacts as $c ) : ?>
								<li><small><?php echo esc_html( $c['label'] ); ?></small>
								<?php if ( $c['href'] ) : ?><a href="<?php echo esc_url( $c['href'], array( 'mailto', 'tel', 'http', 'https' ) ); ?>"<?php echo 0 === strpos( $c['href'], 'http' ) ? ' target="_blank" rel="nofollow noopener"' : ''; ?>><?php echo esc_html( $c['text'] ); ?></a><?php else : echo esc_html( $c['text'] ); endif; ?></li>
							<?php endforeach; ?>
						</ul>
						<p class="muted">As published by the race.</p>
					</section>
				<?php endif; ?>
				<section class="rd-card" aria-labelledby="there-h">
					<h2 id="there-h" style="font-size:20px">Getting there</h2>
					<p style="color:var(--ink-2)"><?php echo esc_html( $r['place'] ?: 'Venue to be confirmed.' ); ?></p>
					<?php if ( null !== $r['lat'] ) : ?>
						<a class="rd-btn" href="<?php echo esc_url( 'https://www.openstreetmap.org/directions?to=' . rawurlencode( $r['lat'] . ',' . $r['lng'] ) ); ?>" target="_blank" rel="noopener">Directions</a>
					<?php endif; ?>
				</section>
				<?php if ( get_the_content() ) : ?><section class="rd-card entry-content"><?php the_content(); ?></section><?php endif; ?>
			</aside>
		</div>
	</div>
	<?php
endwhile;
get_footer();
