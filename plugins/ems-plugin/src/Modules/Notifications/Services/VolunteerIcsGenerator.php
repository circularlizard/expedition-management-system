<?php
declare(strict_types=1);

namespace EMS\Modules\Notifications\Services;

/**
 * Generates RFC 5545 .ics calendar attachments for volunteer availability.
 *
 * Includes ONLY expeditions marked 'yes' or 'if_needed'.
 * Returns null when no 'yes' or 'if_needed' expeditions exist so no empty .ics is attached.
 */
class VolunteerIcsGenerator {

	/**
	 * Generates RFC 5545 calendar content, or null if there are no yes/if_needed events.
	 *
	 * @param array<int, array<string, mixed>> $availability
	 * @param array<int, array<string, mixed>> $eventsById
	 * @param string                           $volunteerEmail
	 */
	public function generateContent( array $availability, array $eventsById = array(), string $volunteerEmail = '' ): ?string {
		$vevents = array();

		foreach ( $availability as $item ) {
			if ( ! is_array( $item ) ) {
				continue;
			}
			$status = strtolower( trim( (string) ( $item['status'] ?? $item['availability_status'] ?? 'no' ) ) );
			if ( ! in_array( $status, array( 'yes', 'if_needed' ), true ) ) {
				continue;
			}

			$expId = (int) ( $item['expeditionId'] ?? $item['expedition_post_id'] ?? 0 );
			if ( $expId <= 0 ) {
				continue;
			}

			$event     = $eventsById[ $expId ] ?? array();
			$title     = trim( (string) ( $item['title'] ?? $event['post_title'] ?? $event['title'] ?? "Expedition #{$expId}" ) );
			$code      = trim( (string) ( $item['code'] ?? $event['ems_event_code'] ?? $event['code'] ?? '' ) );
			$startDate = trim( (string) ( $item['startDate'] ?? $event['ems_start_date'] ?? $event['startDate'] ?? $item['date'] ?? '' ) );
			$endDate   = trim( (string) ( $item['endDate'] ?? $event['ems_end_date'] ?? $event['endDate'] ?? $startDate ) );
			$location  = trim( (string) ( $item['generalLocation'] ?? $item['location'] ?? $event['ems_general_location'] ?? $event['ems_location_name'] ?? $event['ems_start_location'] ?? $event['location'] ?? '' ) );

			if ( $startDate === '' ) {
				continue;
			}
			if ( $endDate === '' ) {
				$endDate = $startDate;
			}

			$dtStart = $this->formatIcsDate( $startDate );
			$dtEnd   = $this->formatExclusiveEndDate( $endDate );
			if ( $dtStart === null || $dtEnd === null ) {
				continue;
			}

			$statusLabel = $status === 'if_needed' ? 'If Needed' : 'Available (Yes)';
			$scope       = strtolower( trim( (string) ( $item['attendanceScope'] ?? $item['attendance_scope'] ?? 'full' ) ) );
			$notes       = trim( (string) ( $item['partialNotes'] ?? $item['partial_notes'] ?? '' ) );
			$partialDays = $item['partialDays'] ?? $item['partial_days'] ?? ( is_array( $item['partialDetails'] ?? null ) ? ( $item['partialDetails']['days'] ?? array() ) : array() );
			$daysList    = is_array( $partialDays )
				? array_values( array_filter( array_map( static fn( $d ): string => trim( (string) $d ), $partialDays ) ) )
				: array();
			$partialNights = $item['partialNights'] ?? $item['partial_nights'] ?? ( is_array( $item['partialDetails'] ?? null ) ? ( $item['partialDetails']['nights'] ?? array() ) : array() );
			$nightsList    = is_array( $partialNights )
				? array_values( array_filter( array_map( static fn( $n ): string => trim( (string) $n ), $partialNights ) ) )
				: array();
			$overnight   = strtolower( trim( (string) ( $item['partialOvernight'] ?? $item['partial_overnight'] ?? ( is_array( $item['partialDetails'] ?? null ) ? ( $item['partialDetails']['canStayOvernight'] ?? '' ) : '' ) ) ) );

			$summary = $code !== '' ? "[{$code}] {$title}" : $title;
			$summary .= " ({$statusLabel})";

			$descParts = array( "Availability: {$statusLabel}" );
			if ( $scope === 'partial' ) {
				$descParts[] = 'Attendance: Partial';
				if ( ! empty( $daysList ) ) {
					$descParts[] = 'Days: ' . implode( ', ', $daysList );
				}
				if ( ! empty( $nightsList ) ) {
					$descParts[] = 'Nights: ' . implode( ', ', $nightsList );
				}
				if ( $overnight === 'yes' ) {
					$descParts[] = 'Overnight: Yes, can stay overnight';
				} elseif ( $overnight === 'no' ) {
					$descParts[] = 'Overnight: Daytime only (no overnight)';
				} elseif ( $overnight === 'unsure' ) {
					$descParts[] = 'Overnight: Unsure';
				}
				if ( $notes !== '' ) {
					$descParts[] = "Notes: {$notes}";
				}
			} else {
				$descParts[] = 'Attendance: Full';
			}
			$description = implode( '\n', $descParts );

			$uid = sprintf(
				'ems-vol-%d-%s@sesscouts.org.uk',
				$expId,
				substr( sha1( $volunteerEmail . '|' . $expId ), 0, 12 )
			);

			$lines = array(
				'BEGIN:VEVENT',
				'UID:' . $this->escapeText( $uid ),
				'DTSTAMP:' . gmdate( 'Ymd\THis\Z' ),
				'DTSTART;VALUE=DATE:' . $dtStart,
				'DTEND;VALUE=DATE:' . $dtEnd,
				'SUMMARY:' . $this->escapeText( $summary ),
				'DESCRIPTION:' . $this->escapeText( $description ),
				'STATUS:TENTATIVE',
			);

			if ( $location !== '' ) {
				$lines[] = 'LOCATION:' . $this->escapeText( $location );
			}

			$lines[] = 'END:VEVENT';
			$vevents[] = implode( "\r\n", $lines );
		}

		if ( empty( $vevents ) ) {
			return null;
		}

		$calendar = array(
			'BEGIN:VCALENDAR',
			'VERSION:2.0',
			'PRODID:-//SE Scouts EMS//Volunteer Portal//EN',
			'CALSCALE:GREGORIAN',
			'METHOD:PUBLISH',
			implode( "\r\n", $vevents ),
			'END:VCALENDAR',
		);

		return implode( "\r\n", $calendar ) . "\r\n";
	}

	/**
	 * Writes the .ics content to a temporary file and returns its path, or null if empty.
	 *
	 * @param array<int, array<string, mixed>> $availability
	 * @param array<int, array<string, mixed>> $eventsById
	 * @param string                           $volunteerEmail
	 */
	public function generateTempFile( array $availability, array $eventsById = array(), string $volunteerEmail = '' ): ?string {
		$content = $this->generateContent( $availability, $eventsById, $volunteerEmail );
		if ( $content === null ) {
			return null;
		}

		$dir      = sys_get_temp_dir();
		$filename = sprintf( 'ems-volunteer-availability-%s.ics', bin2hex( random_bytes( 6 ) ) );
		$path     = rtrim( $dir, DIRECTORY_SEPARATOR ) . DIRECTORY_SEPARATOR . $filename;

		if ( file_put_contents( $path, $content ) === false ) {
			return null;
		}

		return $path;
	}

	private function formatIcsDate( string $dateStr ): ?string {
		try {
			$dt = new \DateTimeImmutable( $dateStr );
			return $dt->format( 'Ymd' );
		} catch ( \Throwable ) {
			return null;
		}
	}

	private function formatExclusiveEndDate( string $dateStr ): ?string {
		try {
			$dt = new \DateTimeImmutable( $dateStr );
			return $dt->modify( '+1 day' )->format( 'Ymd' );
		} catch ( \Throwable ) {
			return null;
		}
	}

	private function escapeText( string $text ): string {
		$text = str_replace( array( "\r\n", "\r", "\n" ), '\n', $text );
		$text = str_replace( array( ',', ';' ), array( '\,', '\;' ), $text );
		return $text;
	}
}
