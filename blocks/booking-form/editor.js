/* Uređivač bloka "Rezervacija termina" – bez build koraka, koristi globalne wp.* pakete. */
( function ( wp ) {
	var el = wp.element.createElement;
	var useState = wp.element.useState;
	var useEffect = wp.element.useEffect;
	var InspectorControls = wp.blockEditor.InspectorControls;
	var useBlockProps = wp.blockEditor.useBlockProps;
	var PanelBody = wp.components.PanelBody;
	var SelectControl = wp.components.SelectControl;
	var Placeholder = wp.components.Placeholder;

	wp.blocks.registerBlockType( 'rzt/booking-form', {
		edit: function ( props ) {
			var attrs = props.attributes;
			var state = useState( [] );
			var services = state[ 0 ];
			var setServices = state[ 1 ];

			useEffect( function () {
				wp.apiFetch( { path: '/rzt/v1/services' } ).then( function ( r ) { setServices( ( r && r.services ) || [] ); } ).catch( function () {} );
			}, [] );

			var serviceOptions = [ { label: '— Klijent bira —', value: 0 } ].concat(
				services.map( function ( s ) {
					return { label: s.name, value: s.id };
				} )
			);

			var selected = services.filter( function ( s ) {
				return s.id === attrs.serviceId;
			} )[ 0 ];
			var staffOptions = [ { label: '— Bilo tko / klijent bira —', value: 0 } ].concat(
				( selected ? selected.staff : [] ).map( function ( m ) {
					return { label: m.name, value: m.id };
				} )
			);

			return el(
				'div',
				useBlockProps(),
				el(
					InspectorControls,
					null,
					el(
						PanelBody,
						{ title: 'Postavke obrasca' },
						el( SelectControl, {
							label: 'Unaprijed odabrana usluga',
							value: attrs.serviceId,
							options: serviceOptions,
							onChange: function ( v ) {
								props.setAttributes( { serviceId: parseInt( v, 10 ) || 0, staffId: 0 } );
							},
						} ),
						attrs.serviceId
							? el( SelectControl, {
									label: 'Unaprijed odabrani zaposlenik',
									value: attrs.staffId,
									options: staffOptions,
									onChange: function ( v ) {
										props.setAttributes( { staffId: parseInt( v, 10 ) || 0 } );
									},
							  } )
							: null
					)
				),
				el(
					Placeholder,
					{
						icon: 'calendar-alt',
						label: 'Rezervacija termina',
						instructions: selected
							? 'Obrazac za uslugu: ' + selected.name
							: 'Obrazac za online rezervaciju prikazat će se na stranici. Postavke su u bočnoj traci.',
					}
				)
			);
		},
		save: function () {
			return null;
		},
	} );
} )( window.wp );
