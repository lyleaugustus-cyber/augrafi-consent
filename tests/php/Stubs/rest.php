<?php
// Minimal stand-ins for WordPress REST classes; WordPress provides the real ones at runtime.

if ( ! class_exists( 'WP_Error', false ) ) {
	class WP_Error {
		private $code;
		private $message;
		private $data;

		public function __construct( $code = '', $message = '', $data = '' ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		public function get_error_code() {
			return $this->code;
		}

		public function get_error_message() {
			return $this->message;
		}

		public function get_error_data() {
			return $this->data;
		}
	}
}

if ( ! class_exists( 'WP_REST_Request', false ) ) {
	class WP_REST_Request {
		private $method;
		private $route;
		private $body    = '';
		private $headers = [];
		private $params  = [];

		public function __construct( $method = 'GET', $route = '' ) {
			$this->method = $method;
			$this->route  = $route;
		}

		public function set_header( $key, $value ) {
			$this->headers[ strtolower( str_replace( '-', '_', $key ) ) ] = $value;
		}

		public function set_body( $body ) {
			$this->body = $body;
		}

		public function get_body() {
			return $this->body;
		}

		public function set_param( $key, $value ) {
			$this->params[ $key ] = $value;
		}

		public function get_param( $key ) {
			return array_key_exists( $key, $this->params ) ? $this->params[ $key ] : null;
		}

		public function get_params() {
			return $this->params;
		}

		public function get_body_params() {
			return [];
		}

		public function get_json_params() {
			$type = isset( $this->headers['content_type'] ) ? $this->headers['content_type'] : '';
			if ( false === stripos( $type, 'json' ) ) {
				return null;
			}
			$data = json_decode( $this->body, true );
			return is_array( $data ) ? $data : null;
		}
	}
}

if ( ! class_exists( 'WP_REST_Response', false ) ) {
	class WP_REST_Response {
		private $data;
		private $status;
		private $headers = [];

		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status;
		}

		public function header( $key, $value, $replace = true ) {
			$this->headers[ $key ] = $value;
		}

		public function get_headers() {
			return $this->headers;
		}

		public function get_data() {
			return $this->data;
		}

		public function get_status() {
			return $this->status;
		}
	}
}
