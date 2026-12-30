import assert from 'node:assert/strict';
import { readFileSync } from 'node:fs';
import test from 'node:test';
import { runInNewContext } from 'node:vm';

const source = readFileSync( new URL( '../../assets/js/open-accessibility-editor.js', import.meta.url ), 'utf8' );

function mount( selectable = true, status = null ) {
	const empty = clientId => ( { clientId, name: 'core/heading', attributes: { content: '' } } );
	let blocks = [ empty( 'first' ), { clientId: 'group', name: 'core/group', innerBlocks: [ empty( 'nested' ) ] } ];
	let render, refresh, notify, snapshot;
	const selections = [];
	const editor = {
		getBlocks: () => blocks,
		getBlock: id => [ blocks[0], ...blocks[1].innerBlocks ].find( block => block.clientId === id )
	};
	const wp = {
		editor: { PluginSidebar: 'sidebar' },
		plugins: { registerPlugin: ( name, plugin ) => { render = plugin.render; } },
		i18n: { __: text => text, _n: text => text, sprintf: ( text, ...args ) => text.replace( /%([12])\$[ds]/g, ( _, i ) => args[i - 1] ) },
		data: {
			select: () => editor,
			dispatch: () => selectable ? { selectBlock: ( ...args ) => selections.push( args ) } : {},
			subscribe: callback => { notify = callback; return () => {}; }
		},
		element: {
			createElement: ( type, props, ...children ) => ( { type, props, children: children.flat() } ),
			useState: init => [ init(), value => { snapshot = value; } ],
			useEffect: effect => effect()
		}
	};
	if ( status ) {
		wp.element.Fragment = 'fragment';
		wp.editor.PluginPrePublishPanel = 'checklist';
		wp.editor.PluginPostStatusInfo = 'status';
		wp.data.useSelect = select => select( () => ( { isCurrentPostPublished: () => status === 'published' } ) );
		if ( status === 'clean' ) {
			blocks = [];
		}
	}
	runInNewContext( source, {
		window: { wp },
		setTimeout: fn => { refresh = fn; return 1; },
		clearTimeout: () => {}
	} );
	const root = render();
	if ( status ) {
		return root.children[1].type();
	}
	const container = root.children[0];
	const view = container.type();
	function buttons() {
		const panel = view.type( { blocks: snapshot } );
		const list = panel.children.find( child => child.type === 'ul' );
		return list ? list.children.flatMap( row => row.children.filter( child => child?.type === 'button' ) ) : [];
	}
	return {
		buttons, selections,
		removeNested() {
			blocks = [ blocks[0], { ...blocks[1], innerBlocks: [] } ];
			notify();
			return refresh;
		}
	};
}

test( 'identical findings select their own block, including a nested block', () => {
	const audit = mount();
	const [ first, nested ] = audit.buttons();
	assert.equal( nested.props.type, 'button' );
	assert.notEqual( first.props['aria-label'], nested.props['aria-label'] );
	nested.props.onClick();
	first.props.onClick();
	assert.deepEqual( audit.selections, [ [ 'nested', 0 ], [ 'first', 0 ] ] );
} );

test( 'deleted targets are safe during debounce and nested findings refresh', () => {
	const audit = mount();
	const nested = audit.buttons()[1];
	const refresh = audit.removeNested();
	nested.props.onClick();
	assert.deepEqual( audit.selections, [] );
	refresh();
	assert.equal( audit.buttons().length, 1 );
} );

test( 'selection controls are omitted without editor selection support', () => {
	assert.equal( mount( false ).buttons().length, 0 );
} );

test( 'drafts use the checklist and published updates use the status area', () => {
	const draft = mount( true, 'draft' );
	assert.equal( draft.type, 'checklist' );
	assert.equal( draft.props.initialOpen, true );
	assert.equal( draft.children[0].children[1].props.type, 'button' );
	assert.equal( mount( true, 'published' ).type, 'status' );
	assert.equal( mount( true, 'clean' ), null );
} );
