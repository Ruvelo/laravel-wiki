<?php

declare(strict_types=1);

// Every string the wiki's pages show. Publish with
// `php artisan vendor:publish --tag=wiki-lang` and copy en/ to your locale
// to translate it.

return [
    'layout' => [
        'search' => 'Search pages…',
        'search_label' => 'Search pages',
        'spaces' => 'Spaces',
        'all_spaces' => 'All spaces…',
        'ask' => 'Ask',
        'all_pages' => 'All pages',
        'recent' => 'Recent changes',
        'new_page' => 'New page',
        'menu' => 'Menu',
        'menu_label' => 'Wiki',
        'edit_menu' => 'Edit this menu',
        'powered_by' => 'Powered by <a href="https://github.com/Ruvelo/laravel-wiki">Laravel Wiki</a> by Ruvelo',
        'on_this_page' => 'On this page',
    ],

    'visibility' => [
        'public' => 'public',
        'members' => 'members',
        'private' => 'private',
        'members_only' => 'Members only',
        'private_badge' => 'Private',
        'members_title' => 'Only signed-in users can see this page',
        'private_title' => 'Only people given access can see this page',
    ],

    'show' => [
        'edit' => 'Edit',
        'history' => 'History',
        'access' => 'Access',
        'last_edited' => 'Last edited',
        'by' => 'by',
        'empty' => 'This page is empty.',
        'what_links_here' => 'What links here',
    ],

    'edit' => [
        'editing' => 'Editing :title',
        'new_page' => 'New page',
        'cancel' => 'Cancel',
        'title' => 'Title',
        'renaming' => 'Renaming keeps the address: :path',
        'space' => 'Space',
        'content' => 'Content',
        'formatting_help' => 'Formatting help',
        'help' => 'Markdown, GitHub-style: <code>## Heading</code>, <code>**bold**</code>, <code>*italic*</code>,
                    <code>- list</code>, <code>- [ ] task</code>, tables and fenced code.
                    Link to another page with <code>[[Page title]]</code> or <code>[[Page title|link text]]</code>.
                    Links to pages that don\'t exist yet show in red. Put <code>[TOC]</code> on its own line for a table of contents.',
        'summary' => 'Summary of changes',
        'optional' => '(optional)',
        'summary_placeholder' => 'Fixed a typo, added the deploy steps…',
        'save' => 'Save changes',
        'create' => 'Create page',
        'preview' => 'Preview',
        'delete' => 'Delete page',
        'confirm_delete' => 'Delete this page and its whole history?',
    ],

    'index' => [
        'title' => 'All pages',
        'count' => '{0} :count pages|{1} :count page|[2,*] :count pages',
        'empty' => 'The wiki is empty.',
        'write_first' => 'Write the first page.',
        'edited' => 'edited :when',
    ],

    'missing' => [
        'none' => 'There is no page here yet.',
        'create' => 'Create “:title”',
        'or_search' => 'Or <a href=":search">search for “:title”</a>,
        or browse <a href=":index">all pages</a>.',
    ],

    'history' => [
        'title' => 'History of :title',
        'heading' => 'History of',
        'current' => '(current)',
        'someone' => 'someone',
    ],

    'recent' => [
        'title' => 'Recent changes',
        'empty' => 'No edits yet.',
    ],

    'revision' => [
        'title' => ':page · revision #:id',
        'all' => 'All revisions',
        'current' => 'current version',
        'restore' => 'Restore this version',
        'changes_since' => 'Changes since #:id',
        'first' => 'First version',
        'renamed' => 'Renamed from “:from” to “:to”.',
        'unchanged' => 'The content didn\'t change.',
        'line_changes' => 'Line changes',
        'unchanged_lines' => '{0} ⋯ :count unchanged lines|{1} ⋯ :count unchanged line|[2,*] ⋯ :count unchanged lines',
    ],

    'search' => [
        'title' => 'Search',
        'title_for' => 'Search: :query',
        'results_for' => 'Results for “:query”',
        'type' => 'Type in the search box above.',
        'nothing' => 'Nothing matches.',
        'create' => 'Create “:query”?',
    ],

    'space' => [
        'new_page' => 'New page here',
        'access' => 'Access',
        'empty' => 'No pages in this space yet.',
        'title' => 'Spaces',
        'new' => 'New space',
        'name' => 'Name',
        'description' => 'Description',
        'who_can_see' => 'Who can see it',
        'everyone' => 'Everyone',
        'members' => 'Signed-in users',
        'private' => 'Only people given access',
        'create' => 'Create space',
    ],

    'access' => [
        'title' => 'Access: :name',
        'heading_page' => 'Who can access “:title”',
        'heading_space' => 'Who can access the :name space',
        'back' => 'Back',
        'page_in_space' => 'This page is in the <a href=":url">:space</a> space, which is :visibility. A page can be stricter than its space, never looser.',
        'space_public' => 'visible to everyone',
        'space_members' => 'visible to signed-in users',
        'space_private' => 'private',
        'who_can_see_page' => 'Who can see this page',
        'as_space' => 'As the space',
        'granted' => 'People and roles given access',
        'abilities_page' => 'View: read. Edit: read and change. Admin: also manage this access. People with access to the whole space also have it here.',
        'abilities_space' => 'View: read. Edit: read and change, and add pages. Admin: also manage this access. Applies to every page in the space.',
        'nobody' => 'Nobody yet.',
        'who' => 'Who',
        'can' => 'Can',
        'remove' => 'Remove',
        'remove_label' => 'Remove :name',
        'give' => 'Give access',
        'user_or_role' => 'User or role',
        'user' => 'User (ID or email)',
        'role' => 'Role',
        'grantee_placeholder' => 'ada@example.com or editors',
        'ability' => 'Ability',
        'can_view' => 'can view',
        'can_edit' => 'can edit',
        'is_admin' => 'is admin',
        'save' => 'Save',
    ],

    'ask' => [
        'title' => 'Ask the wiki',
        'not_set_up' => 'Asking isn’t set up on this wiki yet: it needs an AI provider key (<code>WIKI_AI_KEY</code>). <a href=":search">Search the pages</a> instead.',
        'intro' => 'Answers come only from the pages you can see, with links to them. Check what matters: AI can get things wrong.',
        'question' => 'Your question',
        'ask' => 'Ask',
        'answer' => 'Answer',
        'sources' => 'Sources',
        'pages_read' => 'Pages read',
    ],

    'markdown' => [
        'permalink' => 'Link to this section',
    ],

    'messages' => [
        'created' => 'Page created.',
        'moved' => 'Moved to :space.',
        'no_changes' => 'No changes to save.',
        'saved' => 'Page saved.',
        'deleted' => 'Deleted “:title”.',
        'restored' => 'Restored revision #:id.',
        'access_saved' => 'Access saved.',
        'space_created' => 'Created the :name space.',
        'title_taken' => 'A page with this title already exists.',
        'conflict' => 'Someone else edited this page while you were working on it. Copy your changes, reload, and apply them again.',
        'space_denied' => 'You can’t add pages to that space.',
        'no_user' => 'No user with the ID or email “:grantee”.',
        'space_name_needs_letter' => 'The name needs a letter or a number.',
        'space_taken' => 'A space with this name already exists.',
    ],
];
