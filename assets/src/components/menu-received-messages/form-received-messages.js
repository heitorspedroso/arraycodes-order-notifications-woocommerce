/**
 * External dependencies
 */
import {
	Button,
	Spinner,
	ExternalLink,
	TextareaControl,
	TextControl,
} from '@wordpress/components';
import { close, comment, receipt } from '@wordpress/icons';
import { SectionHeader, Pagination } from '@woocommerce/components';
import { __ } from '@wordpress/i18n';
import { useEffect, useRef, useState } from '@wordpress/element';
import apiFetch from '@wordpress/api-fetch';

const getInitials = ( name, waId ) => {
	const trimmedName = ( name || '' ).trim();
	if ( ! trimmedName ) {
		return waId ? String( waId ).slice( -2 ) : '?';
	}
	const parts = trimmedName.split( ' ' ).filter( Boolean );
	const first = parts[ 0 ][ 0 ];
	const last = parts.length > 1 ? parts[ parts.length - 1 ][ 0 ] : '';
	return ( first + last ).toUpperCase();
};

const PageFormReceivedMessages = () => {
	const [ currentPage, setCurrentPage ] = useState( 1 );
	const [ perPage, setPerPage ] = useState( 25 );
	const [ perPageKey, setPerPageKey ] = useState( 1 );
	const [ totalMessages, setTotalMessages ] = useState( 0 );

	const [ fields, setFields ] = useState( {
		whatsapp_received_messages: [],
		whatsapp_received_messages_by_id: [],
		whatsapp_contact_orders: [],
	} );

	const onPageChange = ( newPage ) => {
		setPerPageKey( ( prevKey ) => prevKey + 1 );
		setCurrentPage( newPage );
	};
	const onPerPageChange = ( newPerPage ) => {
		setPerPageKey( ( prevKey ) => prevKey + 1 );
		setPerPage( newPerPage );
	};

	const [ search, setSearch ] = useState( '' );
	const [ debouncedSearch, setDebouncedSearch ] = useState( '' );

	useEffect( () => {
		// Nothing to search (also when the screen opens): without this, the list and the open
		// conversation were loaded again 400 ms after opening the screen.
		if ( search === debouncedSearch ) {
			return;
		}
		const timeout = setTimeout( () => {
			setCurrentPage( 1 );
			setDebouncedSearch( search );
		}, 400 );
		return () => clearTimeout( timeout );
	}, [ search, debouncedSearch ] );

	const [ waId, setWaId ] = useState( null );
	const [ activeConversationView, setActiveConversationView ] =
		useState( 'chat' );
	const [ isConversationLoading, setIsConversationLoading ] =
		useState( false );
	const openViewMessage = ( idMessage ) => {
		setWaId( idMessage );
		setActiveConversationView( 'chat' );
		setIsConversationLoading( true );
		setFields( ( prevFields ) => ( {
			...prevFields,
			whatsapp_contact_orders: [],
			whatsapp_received_messages: prevFields.whatsapp_received_messages.map(
				( msg ) =>
					String( msg.wa_id ) === String( idMessage )
						? { ...msg, has_unread_user_message: '0' }
						: msg
			),
		} ) );
	};
	const closeViewMessage = () => {
		setWaId( null );
		setFields( ( prevFields ) => ( {
			...prevFields,
			whatsapp_received_messages_by_id: [],
		} ) );
	};

	const [ isLoadingList, setIsLoadingList ] = useState( true );
	const [ isLoadingThread, setIsLoadingThread ] = useState( false );
	const [ isLoadingOrders, setIsLoadingOrders ] = useState( false );

	useEffect( () => {
		if ( waId && activeConversationView === 'orders' ) {
			setIsLoadingOrders( true );
			apiFetch( {
				method: 'GET',
				path: `/arraycodes-order-notifications-woocommerce/v1/get-contact-orders?wa_id=${ waId }`,
			} )
				.then( ( contactOrders ) => {
					if ( contactOrders.result ) {
						setFields( ( prevFields ) => ( {
							...prevFields,
							whatsapp_contact_orders: contactOrders.result,
						} ) );
					}
				} )
				.finally( () => {
					setIsLoadingOrders( false );
				} );
		}
	}, [ waId, activeConversationView ] );

	useEffect( () => {
		if ( currentPage && perPage ) {
			setIsLoadingList( true );
			apiFetch( {
				method: 'GET',
				path: `/arraycodes-order-notifications-woocommerce/v1/get-messages?page=${ currentPage }&per_page=${ perPage }&search=${ encodeURIComponent( debouncedSearch ) }`,
			} )
				.then( ( messages ) => {
					if ( messages.result.messages ) {
						setFields( ( prevFields ) => ( {
							...prevFields,
							whatsapp_received_messages: messages.result.messages,
						} ) );
						setTotalMessages( messages.result.total_messages );
					}
				} )
				.finally( () => {
					setIsLoadingList( false );
				} );
		}
	}, [ currentPage, perPage, perPageKey, debouncedSearch ] );

	useEffect( () => {
		if ( waId ) {
			setIsLoadingThread( true );
			apiFetch( {
				method: 'GET',
				path: `/arraycodes-order-notifications-woocommerce/v1/get-messages-by-id?wa_id=${ waId }`,
			} )
				.then( ( messages ) => {
					if ( messages.result ) {
						setFields( ( prevFields ) => ( {
							...prevFields,
							whatsapp_received_messages_by_id: messages.result,
						} ) );
					}
				} )
				.finally( () => {
					setIsLoadingThread( false );
					setIsConversationLoading( false );
				} );
		}
	}, [ waId ] );

	useEffect( () => {
		// eslint-disable-next-line @typescript-eslint/no-shadow
		const waId = window.localStorage.getItem( 'waId' );
		if ( waId ) {
			setPerPageKey( ( prevKey ) => prevKey + 1 );
			setWaId( waId );
			setIsConversationLoading( true );
			window.localStorage.removeItem( 'waId' );
		}
	}, [] );

	const messagesContainerRef = useRef( null );
	useEffect( () => {
		if ( messagesContainerRef.current ) {
			messagesContainerRef.current.scrollTop =
				messagesContainerRef.current.scrollHeight;
		}
	}, [ fields.whatsapp_received_messages_by_id, isLoadingThread ] );

	const activeThreadHeader =
		fields.whatsapp_received_messages_by_id.length > 0
			? fields.whatsapp_received_messages_by_id[ 0 ]
			: null;

	const renderOrdersContent = () => {
		if ( isLoadingOrders ) {
			return (
				<Spinner
					style={ {
						height: 'calc(4px * 10)',
						width: 'calc(4px * 10)',
					} }
				/>
			);
		}
		if ( fields.whatsapp_contact_orders.length === 0 ) {
			return (
				<p className="whatsapp-orders-empty">
					{ __(
						'No orders linked to this contact yet.',
						'arraycodes-order-notifications-woocommerce'
					) }
				</p>
			);
		}
		return (
			<table className="wp-list-table widefat fixed striped">
				<thead>
					<tr>
						<td>
							{ __( 'Order', 'arraycodes-order-notifications-woocommerce' ) }
						</td>
						<td>{ __( 'Date', 'arraycodes-order-notifications-woocommerce' ) }</td>
						<td>
							{ __( 'Status', 'arraycodes-order-notifications-woocommerce' ) }
						</td>
						<td>
							{ __( 'Total', 'arraycodes-order-notifications-woocommerce' ) }
						</td>
						<td />
					</tr>
				</thead>
				<tbody>
					{ fields.whatsapp_contact_orders.map( ( order ) => (
						<tr key={ order.id }>
							<td>#{ order.order_number }</td>
							<td>
								{ new Date(
									order.date.replace( ' ', 'T' ) + 'Z'
								).toLocaleDateString() }
							</td>
							<td>{ order.status_label }</td>
							<td>{ order.total }</td>
							<td>
								<ExternalLink href={ order.edit_url }>
									{ __(
										'View order',
										'arraycodes-order-notifications-woocommerce'
									) }
								</ExternalLink>
							</td>
						</tr>
					) ) }
				</tbody>
			</table>
		);
	};

	return (
		<div className="my-gutenberg-form">
			<SectionHeader
				title={ __(
					'Received Messages',
					'arraycodes-order-notifications-woocommerce'
				) }
			/>
			<div className="whatsapp-web-layout">
				<div className="whatsapp-sidebar">
					<div className="whatsapp-sidebar-search">
						<TextControl
							__next40pxDefaultSize
							__nextHasNoMarginBottom
							label={ __(
								'Search',
								'arraycodes-order-notifications-woocommerce'
							) }
							hideLabelFromVision
							placeholder={ __(
								'Search by name or phone',
								'arraycodes-order-notifications-woocommerce'
							) }
							value={ search }
							onChange={ setSearch }
						/>
					</div>
					<div className="whatsapp-conversation-list">
						{ isLoadingList ? (
							<Spinner
								style={ {
									height: 'calc(4px * 20)',
									width: 'calc(4px * 20)',
								} }
							/>
						) : (
							fields.whatsapp_received_messages.map(
								( message ) => (
									// eslint-disable-next-line react/jsx-key
									<div
										key={ `${ message.wa_id }-${ message.date_time }` }
										role="button"
										tabIndex={ 0 }
										className={
											'whatsapp-conversation-item' +
											( String( message.wa_id ) ===
											String( waId )
												? ' is-active'
												: '' ) +
											( message.has_unread_user_message ===
											'1'
												? ' has-unread'
												: '' )
										}
										onClick={ () =>
											openViewMessage( message.wa_id )
										}
										onKeyDown={ ( event ) => {
											if (
												event.key === 'Enter' ||
												event.key === ' '
											) {
												openViewMessage(
													message.wa_id
												);
											}
										} }
									>
										<div className="whatsapp-avatar">
											{ getInitials(
												message.user_name,
												message.wa_id
											) }
										</div>
										<div className="whatsapp-conversation-item-body">
											<div className="whatsapp-conversation-item-top">
												<span className="whatsapp-conversation-name">
													{ message.user_name ||
														message.wa_id }
												</span>
												<span className="whatsapp-conversation-date">
													{ new Date(
														message.date_time.replace(
															' ',
															'T'
														) + 'Z'
													).toLocaleDateString() }
												</span>
											</div>
											<div className="whatsapp-conversation-item-bottom">
												<span className="whatsapp-conversation-preview">
													{ message.message }
												</span>
												{ message.has_unread_user_message ===
													'1' && (
													<span className="whatsapp-unread-dot" />
												) }
											</div>
										</div>
									</div>
								)
							)
						) }
					</div>
					<div className="whatsapp-sidebar-pagination">
						<Pagination
							onPageChange={ onPageChange }
							onPerPageChange={ onPerPageChange }
							page={ currentPage }
							perPage={ perPage }
							total={ totalMessages }
						/>
					</div>
				</div>
				<div className="whatsapp-conversation-panel">
					{ ! waId ? (
						<div className="whatsapp-empty-state">
							<span className="whatsapp-empty-state-icon">
								💬
							</span>
							<p>
								{ __(
									'Select a conversation to view messages',
									'arraycodes-order-notifications-woocommerce'
								) }
							</p>
						</div>
					) : (
						<>
							{ isConversationLoading ? (
								<div className="whatsapp-conversation-loading">
									<Spinner
										style={ {
											height: 'calc(4px * 20)',
											width: 'calc(4px * 20)',
										} }
									/>
								</div>
							) : (
								<>
									<div className="whatsapp-conversation-header">
										<div className="whatsapp-avatar">
											{ getInitials(
												activeThreadHeader?.user_name,
												waId
											) }
										</div>
										<div className="whatsapp-conversation-header-info">
											<span className="whatsapp-conversation-header-name">
												{
													activeThreadHeader?.user_name
												}
											</span>
											<ExternalLink
												href={ 'https://wa.me/' + waId }
											>
												{ waId }
											</ExternalLink>
										</div>
										<div className="whatsapp-conversation-header-actions">
											<Button
												icon={ comment }
												iconSize={ 26 }
												label={ __(
													'Messages',
													'arraycodes-order-notifications-woocommerce'
												) }
												showTooltip
												onClick={ () =>
													setActiveConversationView(
														'chat'
													)
												}
												className={
													'whatsapp-header-action-icon' +
													( activeConversationView ===
													'chat'
														? ' is-active'
														: '' )
												}
											/>
											<Button
												icon={ receipt }
												iconSize={ 26 }
												label={ __(
													'Orders',
													'arraycodes-order-notifications-woocommerce'
												) }
												showTooltip
												onClick={ () =>
													setActiveConversationView(
														'orders'
													)
												}
												className={
													'whatsapp-header-action-icon' +
													( activeConversationView ===
													'orders'
														? ' is-active'
														: '' )
												}
											/>
											<Button
												icon={ close }
												iconSize={ 26 }
												label={ __(
													'Close',
													'arraycodes-order-notifications-woocommerce'
												) }
												showTooltip
												onClick={ closeViewMessage }
												className="whatsapp-close-icon"
											/>
										</div>
									</div>
									{ activeConversationView === 'orders' ? (
										<div className="whatsapp-orders-view">
											{ renderOrdersContent() }
										</div>
									) : (
										<>
											{ isLoadingThread ? (
												<Spinner
													style={ {
														height: 'calc(4px * 20)',
														width: 'calc(4px * 20)',
													} }
												/>
											) : (
												<div
													className="div-message"
													ref={
														messagesContainerRef
													}
												>
													{ fields.whatsapp_received_messages_by_id.map(
														// eslint-disable-next-line @typescript-eslint/no-unused-vars
														( message, index ) => (
															// eslint-disable-next-line react/jsx-key
															<div
																className={
																	message.sender_type ===
																	'system'
																		? 'box-message system'
																		: 'box-message user'
																}
																key={ index }
															>
																<div className="div-message-text">
																	{ message.reaction && (
																		<div className="div-message-reaction">
																			{
																				message.reaction
																			}
																		</div>
																	) }
																	{ message.message_type ===
																	'image' ? (
																		<img
																			src={
																				message.message
																			}
																			alt="User-submitted"
																			style={ {
																				maxWidth:
																					'100%',
																				borderRadius:
																					'5px',
																			} }
																			loading="lazy"
																		/>
																	) : message.message_type ===
																	  'audio' ? (
																		<audio
																			controls
																			style={ {
																				maxWidth:
																					'100%',
																			} }
																		>
																			<source
																				src={
																					message.message
																				}
																				type="audio/ogg"
																			/>
																		</audio>
																	) : message.message_type ===
																	  'video' ? (
																		<video
																			controls
																			style={ {
																				maxWidth:
																					'100%',
																				borderRadius:
																					'5px',
																			} }
																		>
																			<source
																				src={
																					message.message
																				}
																				type="video/mp4"
																			/>
																		</video>
																	) : message.message_type ===
																	  'document' ? (
																		<a
																			href={
																				message.message
																			}
																			target="_blank"
																			rel="noreferrer"
																			style={ {
																				display:
																					'flex',
																				alignItems:
																					'center',
																				gap: '6px',
																				textDecoration:
																					'none',
																			} }
																		>
																			<span
																				style={ {
																					fontSize:
																						'20px',
																				} }
																			>
																				📄
																			</span>
																			<span>
																				{ message.message
																					.split(
																						'/'
																					)
																					.pop() }
																			</span>
																		</a>
																	) : (
																		message.message
																	) }
																</div>
																<span>
																	{ new Intl.DateTimeFormat(
																		'en-US',
																		{
																			dateStyle:
																				'short',
																			timeStyle:
																				'short',
																			hourCycle:
																				'h23',
																		}
																	)
																		.format(
																			new Date(
																				message.date_time.replace(
																					' ',
																					'T'
																				) +
																					'Z'
																			)
																		)
																		.replace(
																			', ',
																			' - '
																		) }
																	{ message.sender_type ===
																		'system' && (
																		<div
																			className={
																				'whatsapp-checks status-' +
																				message.status
																			}
																		></div>
																	) }
																</span>
															</div>
														)
													) }
												</div>
											) }
											<div className={ 'response-chat' }>
												<div className="premium-function">
													<span>
														<ExternalLink
															href="https://woocommerce.com/products/notifications-with-whatsapp/"
															className="link-premium-function"
														>
															Unlock with Premium
														</ExternalLink>
													</span>
													<TextareaControl
														__nextHasNoMarginBottom
														rows={ 2 }
														label={ __(
															'Enter your message',
															'arraycodes-order-notifications-woocommerce'
														) }
														disabled
													/>
													<Button variant="secondary" disabled>
														{ __(
															'Send',
															'arraycodes-order-notifications-woocommerce'
														) }
													</Button>
												</div>
											</div>
										</>
									) }
								</>
							) }
						</>
					) }
				</div>
			</div>
		</div>
	);
};
export default PageFormReceivedMessages;
