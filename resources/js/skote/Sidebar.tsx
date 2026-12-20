import { useEffect, useState } from "react";
import { Link, useLocation } from "react-router";
import type { MenuItem, MenuSection } from "./menus";

function isActive(item: MenuItem, pathname: string): boolean {
  if (item.path) return pathname === item.path;
  return (item.children ?? []).some((child) => isActive(child, pathname));
}

function MenuEntry({ item, pathname }: { item: MenuItem; pathname: string }) {
  const active = isActive(item, pathname);
  const [open, setOpen] = useState(active);

  // Expand the group containing the current page after navigation.
  useEffect(() => {
    if (active) setOpen(true);
  }, [active]);

  if (!item.children) {
    return (
      <li className={active ? "mm-active" : undefined}>
        <Link to={item.path ?? "#"} className={active ? "active" : undefined}>
          {item.icon && <i className={`bx ${item.icon}`} />}
          <span>{item.label}</span>
        </Link>
      </li>
    );
  }

  return (
    <li className={active ? "mm-active" : undefined}>
      <a
        href="#"
        className="has-arrow"
        aria-expanded={open}
        onClick={(event) => {
          event.preventDefault();
          setOpen((value) => !value);
        }}
      >
        {item.icon && <i className={`bx ${item.icon}`} />}
        <span>{item.label}</span>
      </a>
      <ul className={`sub-menu mm-collapse ${open ? "mm-show" : ""}`} aria-expanded={open}>
        {item.children.map((child) => {
          const childActive = isActive(child, pathname);
          return (
            <li key={child.path} className={childActive ? "mm-active" : undefined}>
              <Link to={child.path ?? "#"} className={childActive ? "active" : undefined}>
                {child.label}
              </Link>
            </li>
          );
        })}
      </ul>
    </li>
  );
}

export default function Sidebar({ sections }: { sections: MenuSection[] }) {
  const { pathname } = useLocation();

  return (
    <div className="vertical-menu">
      <div className="h-100 overflow-y-auto df-sidebar-scroll">
        <div id="sidebar-menu">
          <ul className="metismenu list-unstyled" id="side-menu">
            {sections.map((section) => (
              <SidebarSection key={section.title} section={section} pathname={pathname} />
            ))}
          </ul>
        </div>
      </div>
    </div>
  );
}

function SidebarSection({ section, pathname }: { section: MenuSection; pathname: string }) {
  return (
    <>
      <li className="menu-title">{section.title}</li>
      {section.items.map((item) => (
        <MenuEntry key={item.label} item={item} pathname={pathname} />
      ))}
    </>
  );
}
