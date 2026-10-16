<?php

namespace page;

use function str_repeat;
/**
 * @author Goral64
 */
class Html
{
	public static function tag(string $tag, string $content, string $attributes = ""): string
    {
		return "<$tag" . ($attributes ? " " . $attributes : "") . ">$content</$tag>";
	}
	public static function tagShort(string $tag, string $content, string $attributes = ""): string
	{
		return "<$tag" . ($attributes ? " " . $attributes : "") . ($content ? ">$content</$tag>" : " />");
	}
	public static function html(string $content, string $attributes = ""): string
	{
		return self::tag("html", $content, $attributes);
	}
    public static function head(string $content, string $attributes = ""): string
    {
        return self::tag("head", $content, $attributes);
    }
    public static function title(string $content, string $attributes = ""): string
    {
        return self::tag("title", $content, $attributes);
    }

    public static function body(string $content, string $attributes = ""): string
	{
		return self::tag("body", $content, $attributes);
	}
	public static function div(string $content, string $attributes = ""): string
	{
		return self::tag("div", $content, $attributes);
	}
	public static function a(string $href, string $content, string $attributes = ""): string
	{
		return self::tag("a", $content, "href='$href' " . $attributes);
	}
	public static function img(string $src, string $title = "", string $attributes = ""): string
	{
		return self::tagShort("img", "", "src='$src' " . ($title ? "title='$title' alt='$title'" : "") . $attributes);
	}
    public static function svg(string $content, string $attributes = ""): string
    {
        return self::tag("svg", $content, $attributes);
    }
    public static function path(string $content, string $attributes = ""): string
    {
        return self::tagShort("path", $content, $attributes);
    }
	public static function h1(string $content, string $attributes = ""): string
	{
		return self::tag("h1", $content, $attributes);
	}
	public static function h3(string $content, string $attributes = ""): string
	{
		return self::tag("h3", $content, $attributes);
	}
	public static function span(string $content, string $attributes = ""): string
	{
		return self::tag("span", $content, $attributes);
	}
	public static function pre(string $content, string $attributes = ""): string
	{
		return self::tag("pre", $content, $attributes);
	}
	public static function br(int $count = 1): string
	{
		return str_repeat("<br />", $count);
	}
	public static function form(string $content, string $attributes = ""): string
	{
		return self::tag("form", $content, $attributes);
	}
    public static function em(string $content, string $attributes = ""): string
    {
        return self::tag("em", $content, $attributes);
    }
	public static function i(string $content, string $attributes = ""): string
	{
		return self::tag("i", $content, $attributes);
	}
	public static function b(string $content): string
	{
		return self::tag("strong", $content);
	}
	public static function button(string $content, string $attributes = ""): string
	{
		return self::tag("button", $content, $attributes);
	}
	public static function address(string $content): string
	{
		return self::tag("address", $content);
	}
	public static function label(string $content, string $attributes = ""): string
	{
		return self::tag("label", $content, $attributes);
	}
	public static function hidden(string $name, string $value, string $attributes = ""): string
	{
		return self::tag("input", "", "type='hidden' name='$name' value='$value' $attributes");
	}
	public static function option(string $id, string $name, bool $selected = false): string
	{
		return self::tag("option", $name, " value='$id'" . ($selected ? " selected" : ""));
	}
	public static function select(string $name, string $options, string $attributes = ""): string
	{
		return self::tag("select", $options, "name='$name'" . ($attributes ? " " . $attributes : ""));
	}
	public static function script(string $script, bool $file = false): string
	{
		if($file)
		{
			return "\n" . self::tag("script", "", "src='$script' type='javascript'") . "\n";
		}
		return "\n" . self::tag("script", "\n" . $script . "\n", "type='text/javascript'") . "\n";
	}
    public static function scriptJs(string $script = '', string $src = '', string $attribute = ''): string
    {
        if(empty($script))
        {
            return self::tag("script", $script, (!empty($src) ? "src='$src' " : "") . $attribute);
        }
        return self::tag("script", $script, $attribute);
    }

    public static function styleCss(string $style, string $src, string $attribute): string
    {
        if(empty($style))
        {
            return self::tagShort("link", $style, (!empty($src) ? "href='$src' rel='stylesheet'" : "") . $attribute);
        }
        return self::tag("style", $style, $attribute);
    }

    public static function hr(string $attribute): string
    {
        return self::tag("hr", "", $attribute);
    }
}

