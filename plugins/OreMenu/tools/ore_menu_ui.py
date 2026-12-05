# Generates plugins/OreMenu/resources/pack/ui/ore_menu.json (kept in sync with Layout.php)
import json, sys
NAV_ROWS = 9
SLOT_TAB, SLOT_SECTION = 0, 9
SLOT_TITLE, SLOT_BANNER, SLOT_HEADING, SLOT_BODY, SLOT_PRIMARY, SLOT_ROW = 18, 19, 20, 21, 22, 23
ROWS = 6
SELECTED = "§q"

def rect(size, offset=None, color=None, **kw):
    d = {"size": size}
    if offset: d["offset"] = offset
    if color is not None: d["color"] = color
    d.update(kw)
    return d

TL = {"anchor_from": "top_left", "anchor_to": "top_left"}
HOVER = {"binding_type": "collection", "binding_collection_name": "container_items", "binding_name": "#hover_text", "binding_condition": "always"}
ITEM = {"binding_type": "collection", "binding_collection_name": "container_items", "binding_name": "#item_id_aux", "binding_condition": "always"}
# a slot has text exactly when it has an item (Layout::text): test the item, which a press does not empty
FILLED = "(#item_id_aux > 0)"
# read from the latch: the name of the slot as it was before a press emptied it
IS_SELECTED = "(not ((#saved - '%s') = #saved))" % SELECTED
# the latch of the part around: the client empties #hover_text of every slot for 50 to 100 ms on each press
# (bedrock-research HOST-50), so the text is drawn from the last name that was not empty (BND-18)
LATCHED = {"binding_type": "view", "source_control_name": "latch", "resolve_sibling_scope": True,
           "source_property_name": "#saved", "target_property_name": "#saved", "binding_condition": "always"}

d = {"namespace": "ore_menu"}
d["rect"] = {"type": "image", "texture": "textures/ui/White", **TL}
# a latch keeps the last name of its slot that was not empty. It hides only while the name is empty and the slot has an
# item (a press), and reads the name again each time it shows. It sits beside the controls that read it, never under a
# control that hides by name (it would never show and never read)
d["latch"] = {"type": "panel", "size": [0, 0], "property_bag": {"#saved": ""}, "bindings": [
    HOVER, ITEM,
    {"binding_type": "view", "binding_condition": "always", "source_property_name": "(not ((#hover_text = '') and (#item_id_aux > 0)))", "target_property_name": "#visible"},
    {"binding_type": "collection", "binding_collection_name": "container_items", "binding_name": "#hover_text", "binding_name_override": "#saved", "binding_condition": "visible"}
]}
d["slot_label"] = {
    "type": "label", "localize": False, "text": "#text", "anchor_from": "left_middle", "anchor_to": "left_middle", "layer": 6,
    "$source|default": "(#saved - '§o' - '§f' - '§r' - '%s')" % SELECTED,
    "bindings": [LATCHED, {"binding_type": "view", "binding_condition": "always", "source_property_name": "$source", "target_property_name": "#text"}]
}
# a look that shows only while its slot has an item. Never an ancestor of a button: a bound #visible above a drop
# button empties every slot name of the window on a drop (bedrock-research INP-46)
d["look"] = {"type": "panel", "size": ["100%", "100%"], "bindings": [ITEM, {"binding_type": "view", "binding_condition": "always", "source_property_name": FILLED, "target_property_name": "#visible"}]}
d["selected_look"] = {"type": "panel", "size": ["100%", "100%"], "bindings": [LATCHED, {"binding_type": "view", "binding_condition": "always", "source_property_name": IS_SELECTED, "target_property_name": "#visible"}]}
# A press is a quick move of the button stack to the inventory of the player (button.container_auto_place), which the
# server cancels. Mouse and touch both send it while the inventory has room. A drop (button.drop_one) works with a full
# inventory too, but the client stops drawing the whole window for about 120 ms on each drop (bedrock-research INP-46):
# the server names the window MARKER_DROP only when the inventory is full (MenuWindow)
d["slot_button"] = {
    "type": "button", "$ore_press|default": "button.container_auto_place", "size": ["100%", "100%"], "layer": 1,
    "default_control": "default", "hover_control": "hover", "pressed_control": "pressed", "locked_control": "locked",
    "sound_name": "random.click", "sound_volume": 1.0, "sound_pitch": 1.0,
    "bindings": [
        {"binding_type": "collection_details", "binding_collection_name": "container_items"},
        ITEM,
        {"binding_type": "view", "binding_condition": "always", "source_property_name": FILLED, "target_property_name": "#enabled"}
    ],
    "button_mappings": [
        {"from_button_id": "button.menu_select", "to_button_id": "$ore_press", "mapping_type": "pressed", "consume_event": False},
        {"from_button_id": "button.menu_ok", "to_button_id": "$ore_press", "mapping_type": "pressed", "consume_event": False}
    ]
}
d["empty"] = {"type": "panel", "size": ["100%", "100%"]}
d["selected_face"] = {"type": "panel", "size": ["100%", "100%"], "controls": [
    {"top@ore_menu.rect": rect(["100%", 1], color=[0.169, 0.173, 0.173])},
    {"face@ore_menu.rect": rect(["100%", "100% - 2px"], [0, 1], [0.282, 0.286, 0.290])},
    {"bottom@ore_menu.rect": rect(["100%", 1], color=[0.353, 0.357, 0.361], anchor_from="bottom_left", anchor_to="bottom_left")}
]}
d["focus_frame"] = {"type": "panel", "size": ["100%", "100%"], "controls": [
    {"top@ore_menu.rect": rect(["100%", 1], color=[1, 1, 1])},
    {"bottom@ore_menu.rect": rect(["100%", 1], color=[1, 1, 1], anchor_from="bottom_left", anchor_to="bottom_left")},
    {"left@ore_menu.rect": rect([1, "100%"], color=[1, 1, 1])},
    {"right@ore_menu.rect": rect([1, "100%"], color=[1, 1, 1], anchor_from="top_right", anchor_to="top_right")}
]}
d["icon"] = {"type": "custom", "renderer": "inventory_item_renderer", "size": [16, 16], "anchor_from": "left_middle", "anchor_to": "left_middle", "layer": 5,
    "bindings": [ITEM]}

# navigation: row r shows the tab of slot SLOT_TAB + r or the section heading of slot SLOT_SECTION + r
d["nav_header"] = {"type": "panel", "size": [120, 20], "controls": [{"look@ore_menu.look": {"controls": [
    {"latch@ore_menu.latch": {}},
    {"text@ore_menu.slot_label": {**TL, "offset": [8, 7], "color": [0.816, 0.820, 0.831], "font_scale_factor": 0.8}},
    {"line_dark@ore_menu.rect": rect(["100%", 1], [0, 18], [0.114, 0.118, 0.122])},
    {"line_light@ore_menu.rect": rect(["100%", 1], [0, 19], [0.271, 0.275, 0.278])}
]}}]}
d["nav_tab"] = {"type": "panel", "size": [120, 20], "controls": [
    {"latch@ore_menu.latch": {}},
    {"selected@ore_menu.selected_look": {"controls": [{"face@ore_menu.selected_face": {}}]}},
    {"button@ore_menu.slot_button": {"controls": [
        {"default@ore_menu.empty": {}}, {"hover@ore_menu.focus_frame": {}}, {"pressed@ore_menu.selected_face": {}}, {"locked@ore_menu.empty": {}}
    ]}},
    {"icon@ore_menu.icon": {"offset": [6, 0]}},
    {"text@ore_menu.slot_label": {"offset": [28, 0], "color": [1, 1, 1], "$source": "(#saved - '§o' - '§f' - '§r' - '§e' - '§b' - '§d' - '%s')" % SELECTED}}
]}
# A part of the window at a fixed place, drawn from one slot. Only a stack panel takes collection_name: a plain panel
# ignores it, and its child would read no slot
def at(name, template, index, offset, size):
    return {name: {"type": "stack_panel", "orientation": "vertical", "size": size, "offset": offset, **TL, "layer": 3,
                   "collection_name": "container_items", "controls": [{f"part@ore_menu.{template}": {"collection_index": index}}]}}

nav_rows = []
for r in range(NAV_ROWS):
    # a row is a heading or a tab: both are drawn at the same place, each from its own slot
    nav_rows.append(at(f"header_{r}", "nav_header", SLOT_SECTION + r, [1, 24 + r * 20], [120, 20]))
    nav_rows.append(at(f"tab_{r}", "nav_tab", SLOT_TAB + r, [1, 24 + r * 20], [120, 20]))

# content: fixed places, so that nothing above a button hides by binding
d["banner"] = {"type": "panel", "size": [253, 18], "controls": [{"look@ore_menu.look": {"controls": [
    {"latch@ore_menu.latch": {}},
    {"border@ore_menu.rect": rect([253, 18], None, [0.118, 0.118, 0.122])},
    {"face@ore_menu.rect": rect([251, 16], [1, 1], [0.192, 0.196, 0.200])},
    {"text@ore_menu.slot_label": {"offset": [7, 0], "color": [1, 1, 1], "font_scale_factor": 0.8, "$source": "(#saved - '§o')"}}
]}}]}
d["heading"] = {"type": "panel", "size": [237, 16], "controls": [
    {"latch@ore_menu.latch": {}},
    {"text@ore_menu.slot_label": {"color": [1, 1, 1], "$source": "(#saved - '§o')"}}
]}
d["body"] = {"type": "panel", "size": [237, 140], "controls": [
    {"latch@ore_menu.latch": {}},
    {"text@ore_menu.slot_label": {"size": [237, "default"], **TL, "color": [0.694, 0.698, 0.710], "font_scale_factor": 0.8, "$source": "(#saved - '§o')"}}
]}
d["row_face"] = {"type": "panel", "size": ["100%", "100%"], "$row_color|default": [0.192, 0.196, 0.200], "controls": [
    {"outline@ore_menu.rect": rect(["100%", "100%"], None, [0.118, 0.118, 0.122])},
    {"face@ore_menu.rect": rect(["100% - 2px", "100% - 2px"], [1, 1], "$row_color", layer=1)}
]}
d["row"] = {"type": "panel", "size": [237, 18], "controls": [
    {"latch@ore_menu.latch": {}},
    {"button@ore_menu.slot_button": {"controls": [
        {"default@ore_menu.row_face": {}},
        {"hover@ore_menu.row_face": {"$row_color": [0.353, 0.357, 0.361]}},
        {"pressed@ore_menu.row_face": {"$row_color": [0.271, 0.275, 0.278]}},
        {"locked@ore_menu.empty": {}}
    ]}},
    {"icon@ore_menu.icon": {"offset": [3, 0]}},
    {"text@ore_menu.slot_label": {"offset": [23, 0], "size": [208, "default"], "color": [1, 1, 1], "$source": "(#saved - '§o')"}}
]}
def primary_face(press, color):
    return {"type": "panel", "size": ["100%", "100%"], "controls": [
        {"outline@ore_menu.rect": rect(["100%", "100%"], None, [0.118, 0.118, 0.122])},
        {"face@ore_menu.rect": rect(["100% - 2px", 18], [1, 1 + press], color, layer=1)},
        {"light_top@ore_menu.rect": rect(["100% - 2px", 1], [1, 1 + press], [1, 1, 1], alpha=0.2, layer=2)},
        {"depth@ore_menu.rect": rect(["100% - 2px", 2 - press], [1, 19 + press], [0.114, 0.302, 0.075], layer=1)} if press < 2 else
        {"depth@ore_menu.rect": rect(["100% - 2px", 1], [1, 20], [0.220, 0.494, 0.141], layer=1)}
    ]}
d["primary_face"] = primary_face(0, [0.220, 0.494, 0.141])
d["primary_face_hover"] = primary_face(0, [0.153, 0.357, 0.102])
d["primary_face_pressed"] = primary_face(2, [0.220, 0.494, 0.141])
# the text is beside the button, not in its faces: a face shows only while hovered or pressed, and a latch in it would
# start empty in the middle of a press
d["primary"] = {"type": "panel", "size": [237, 22], "controls": [
    {"latch@ore_menu.latch": {}},
    {"text@ore_menu.slot_label": {"anchor_from": "center", "anchor_to": "center", "offset": [0, -1], "color": [1, 1, 1], "shadow": True, "layer": 8, "$source": "(#saved - '§o')"}},
    {"button@ore_menu.slot_button": {"controls": [
        {"default@ore_menu.primary_face": {}},
        {"hover@ore_menu.primary_face_hover": {}},
        {"pressed@ore_menu.primary_face_pressed": {}},
        {"locked@ore_menu.empty": {}}
    ]}}
]}


content = [
    
    at("heading", "heading", SLOT_HEADING, [134, 27], [237, 16]),
    at("body", "body", SLOT_BODY, [134, 45], [237, 140]),
] + [at(f"row_{i}", "row", SLOT_ROW + i, [134, 76 + i * 19], [237, 18]) for i in range(ROWS)] + [
    at("primary", "primary", SLOT_PRIMARY, [134, 188], [237, 22]),
    # the result of the last press, under the rows: it takes no room when there is none
    at("banner", "banner", SLOT_BANNER, [126, 193], [253, 18])
]
d["title_text"] = {"type": "panel", "size": [340, 18], "controls": [
    {"latch@ore_menu.latch": {}},
    {"label@ore_menu.slot_label": {"anchor_from": "center", "anchor_to": "center", "color": [0.192, 0.196, 0.200]}}
]}
title = at("title", "title_text", SLOT_TITLE, [22, 1], [340, 18])
d["window"] = {"type": "panel", "size": [384, 216], "layer": 2, "controls": [
    {"outline@ore_menu.rect": rect(["100%", "100%"], None, [0.082, 0.082, 0.086], layer=1)},
    {"title_face@ore_menu.rect": rect([382, 18], [1, 1], [0.902, 0.910, 0.922], layer=2)},
    {"title_light@ore_menu.rect": rect([382, 1], [1, 19], [0.922, 0.929, 0.937], layer=2)},
    {"title_shade@ore_menu.rect": rect([382, 2], [1, 20], [0.694, 0.698, 0.710], layer=2)},
    {"nav_face@ore_menu.rect": rect([120, 192], [1, 23], [0.192, 0.196, 0.200], layer=2)},
    {"nav_line@ore_menu.rect": rect([1, 192], [121, 23], [0.118, 0.118, 0.122], layer=2)},
    {"content_face@ore_menu.rect": rect([261, 192], [122, 23], [0.282, 0.286, 0.290], layer=2)},
    title, *nav_rows, *content,
    {"close@common.close_button": {"layer": 4}}
]}
d["empty_cell"] = {"type": "panel", "size": [18, 18]}
d["overlay"] = {"type": "panel", "size": ["100%", "100%"], "layer": 1, "$ore_menu_title": "$container_title", "controls": [{"host": {
    "type": "panel", "size": ["100%", "100%"], "ignored": "(not (($ore_menu_title = '§o§m§n§u') or ($ore_menu_title = '§o§m§n§d')))",
    "variables": [{"requires": "($ore_menu_title = '§o§m§n§d')", "$ore_press": "button.drop_one"}], "controls": [
        {"entity_ui_hide_vanilla": {"type": "panel", "size": [0, 0], "property_bag": {"#entity_ui_vanilla_visible": False}}},
        {"cover": {"type": "input_panel", "modal": True, "size": ["100%", "100%"], "layer": 1,
            # Escape (and back on phones) closes the window: the modal panel takes it otherwise
            "button_mappings": [{"from_button_id": "button.menu_cancel", "to_button_id": "button.menu_exit", "mapping_type": "global", "consume_event": True}],
            "controls": [
                {"sync_grid": {"type": "grid", "size": [162, 108], "grid_rescaling_type": "horizontal", "maximum_grid_items": 54,
                               "collection_name": "container_items", "grid_item_template": "ore_menu.empty_cell"}},
                {"window@ore_menu.window": {}}
            ]}}
    ]}}]}

header = """// The menu window of OreMenu (MenuWindow): drawn over the chest screen of the menu entity named "§o§m§n§u".
// Generated by tools/ore_menu_ui.py, which follows Layout.php: change that file, not this one.
// The server writes the window in the names of the slot items (Layout::SLOT_*). A press quick-moves a button slot
// (button.container_auto_place), or drops one item of it (button.drop_one) in a window named "§o§m§n§d" (a full
// inventory); buttons are full stacks. Everything has a fixed place and no bound #visible is above a
// button: on a drop, a bound #visible above the button empties the names of every slot (bedrock-research INP-46).
// Every text is read through a latch beside it (ore_menu.latch): a press empties the names for a moment (HOST-50).
// Showing another page rewrites the slots: the window stays open. Ore UI colors, one texture pixel per GUI pixel.
"""
open(sys.argv[1], "w").write(header + json.dumps(d, indent=2, ensure_ascii=False) + "\n")
